import TomSelect from 'tom-select/base';
import removeButton from 'tom-select/plugins/remove_button/plugin.js';

TomSelect.define('remove_button', removeButton);

/** How long a value waits for a dropdown that is still being added to the page. */
const PENDING_LIFETIME = 10_000;

/** Every live dropdown. One set of window listeners serves all of them. */
const dropdowns = new Set();

/**
 * Values dispatched through tom_select_set_value before the target dropdown
 * exists (for example while a modal is still opening). Consumed on init.
 */
const pendingValues = new Map();

const toKey = (value) => String(value);

const toList = (value) => (Array.isArray(value) ? value : [value]);

const isEmpty = (value) => value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0);

/** The same for 5 and "5": a select holds strings, the parent usually integers. */
const fingerprint = (value) => JSON.stringify(isEmpty(value) ? [] : toList(value).map(toKey));

/** Tom Select adds $order and $div to the option objects it receives, so hand it copies. */
const copy = (options) => (Array.isArray(options) ? options.map((option) => ({ ...option })) : []);

const detailOf = (event) => (Array.isArray(event?.detail) ? event.detail[0] : event?.detail) ?? {};

window.addEventListener('tom_select_set_value', (event) => {
    const detail = detailOf(event);

    Object.entries(detail.fields ?? detail).forEach(([name, payload]) => {
        const targets = [...dropdowns].filter((dropdown) => dropdown.name === name);

        if (targets.length === 0) {
            pendingValues.set(name, { payload, at: Date.now() });
        }

        targets.forEach((dropdown) => dropdown.setFromPayload(payload));
    });
});

window.addEventListener('tom_select_set_reset', (event) => {
    const { fields, owner } = detailOf(event);
    const names = Array.isArray(fields) ? fields : [];

    dropdowns.forEach((dropdown) => {
        if (names.length ? names.includes(dropdown.name) : dropdown.isInside(owner)) {
            dropdown.reset();
        }
    });
});

window.addEventListener('alert', (event) => {
    const { type, data } = detailOf(event);

    if (type === 'error' && data?.validation_errors) {
        dropdowns.forEach((dropdown) => dropdown.showError(data.validation_errors[dropdown.name]));
    }
});

// Values meant for the page being left must not reach a dropdown of the same name on the next one.
document.addEventListener('livewire:navigating', () => pendingValues.clear());

const takePending = (name) => {
    const pending = pendingValues.get(name);

    pendingValues.delete(name);

    return pending && Date.now() - pending.at < PENDING_LIFETIME ? pending : null;
};

/*
 * Tom Select and the request bookkeeping live outside of Alpine's reactive data:
 * neither needs to be observed, and proxying a Tom Select instance is slow.
 */
const wireTomselect = (config) => {
    let select = null;
    let alive = false;
    let defaults = [];
    let results = new Map();
    let searched = false;
    let failed = false;
    let searchId = 0;
    let lookupId = 0;
    let changeId = 0;
    let unavailable = new Set();
    let stopIntercepting = null;

    return {
        error: null,
        name: config.name,

        init() {
            alive = true;
            defaults = config.options;
            select = new TomSelect(this.$refs.select, this.settings());
            dropdowns.add(this);

            select.on('change', () => {
                this.error = null;
            });

            if (config.searchable) {
                // Back to the default list once the text no longer describes a search, or the dropdown closes.
                select.on('type', (text) => {
                    if (text.length < Math.max(1, config.minSearchLength)) {
                        this.restoreDefaults();
                    }
                });
                select.on('dropdown_close', () => {
                    this.restoreDefaults();
                    results.clear();
                });
            }

            this.applyValue(this.$wire.value, true);

            const pending = takePending(config.name);

            if (pending) {
                this.setFromPayload(pending.payload);
            }

            // Runs before Livewire updates the value, so the watcher below finds the options in place.
            stopIntercepting = this.$wire.$interceptMessage(({ onSuccess }) => {
                onSuccess(({ payload }) => this.receive(payload?.effects?.tomselect));
            });

            this.$wire.$watch('value', (value) => this.syncValue(value));
            this.$wire.$watch('disabled', (disabled) => this.setDisabled(disabled));
        },

        destroy() {
            alive = false;
            dropdowns.delete(this);

            if (typeof stopIntercepting === 'function') {
                stopIntercepting();
            }

            select?.destroy();
            select = null;
        },

        settings() {
            const settings = {
                valueField: 'id',
                labelField: 'name',
                searchField: ['name'],
                maxOptions: null,
                // Tom Select waits for both one after the other. Rendering needs no delay, searching does.
                refreshThrottle: 0,
                loadThrottle: config.loadThrottle,
                options: copy(defaults),
                plugins: config.removeButton ? ['remove_button'] : [],
                shouldLoad: (query) => config.searchable && query.length >= config.minSearchLength,
                load: (query, callback) => this.load(query, callback),
                render: {
                    // "html" and "item_html" come from map() and are trusted server output.
                    option: (item, escape) => item.html ?? `<div class="py-1"><span class="text-muted">${escape(item.name)}</span></div>`,
                    item: (item, escape) => item.item_html ?? `<div>${escape(item.name)}</div>`,
                    no_results: (data, escape) => `<div class="no-results">${escape(failed ? config.messages.failed : config.messages.empty)}</div>`,
                },
            };

            if (config.loadOnFocus) {
                settings.preload = 'focus';
            }

            if (config.searchable) {
                // The server decides what matches (it may search columns that are not part of
                // the label), so do not filter again, and skip building the accent tables.
                settings.score = () => () => 1;
                settings.diacritics = false;
            }

            if (config.createEvent || config.createLoad.length) {
                settings.create = (input) => {
                    this.requestCreate(input);

                    return false;
                };
            }

            return settings;
        },

        /**
         * Called by Tom Select with the typed text, or with '' to fetch the default list on focus.
         */
        async load(query, callback) {
            const id = ++searchId;
            let options = results.get(query);
            let problem = null;

            if (!options) {
                try {
                    options = await this.$wire.searchBuilder(query);
                } catch (error) {
                    problem = error;
                }
            }

            if (!alive) {
                return;
            }

            // The text changed, or the dropdown closed and cleared it: nobody waits for this answer.
            if (id !== searchId || select.inputValue() !== query) {
                this.finishLoading();

                return;
            }

            failed = problem !== null || !Array.isArray(options);

            if (failed) {
                console.error('[wire-tomselect] Could not load the options.', problem);
                options = [];
                // Fetch the default list again on the next focus.
                select.wrapper.classList.remove('preloaded');
            } else if (query === '') {
                defaults = options;
            } else {
                results.set(query, options);
            }

            searched = query !== '';
            // Forgets loaded terms and every option that is not selected, so exactly the answer
            // is shown, and a term that failed can be tried again.
            select.clearOptions();
            callback(copy(options));
        },

        /**
         * What Tom Select's load callback does, without reopening a closed dropdown.
         */
        finishLoading() {
            select.loading = Math.max(select.loading - 1, 0);

            if (!select.loading) {
                select.wrapper.classList.remove(select.settings.loadingClass);
            }
        },

        /**
         * Options the server sent along with a response, because a parent changed the
         * value or a prop the options depend on.
         */
        receive(effect) {
            if (!effect || !alive) {
                return;
            }

            if (effect.options) {
                defaults = effect.options;
                results.clear();
                unavailable.clear();
                searchId++;
                searched = false;
                failed = false;
                select.wrapper.classList.remove('preloaded');
                this.showDefaults();
            } else if (effect.selected) {
                select.addOptions(copy(effect.selected));
            }

            // The server has already looked: do not ask again for what it could not find.
            this.serverAnswered = true;
            queueMicrotask(() => this.$nextTick(() => {
                this.serverAnswered = false;
            }));
        },

        serverAnswered: false,

        requestCreate(text) {
            if (config.createEvent) {
                this.$wire.$dispatch(config.createEvent, { text });

                return;
            }

            this.$wire.$dispatch('loadComponent', {
                action: config.createLoad[0] ?? '',
                component: config.createLoad[1] ?? '',
                data: { text, field_name: config.name, extra: config.createLoad },
            });
        },

        hasOption(value) {
            return Object.prototype.hasOwnProperty.call(select.options, toKey(value));
        },

        applyValue(value, silent = false) {
            this.error = null;

            if (isEmpty(value)) {
                select.clear(silent);

                return;
            }

            select.setValue(Array.isArray(value) ? [...value] : value, silent);
        },

        /**
         * The bound value changed. Load any option we do not have yet, then select it.
         */
        async syncValue(value) {
            // Also when the value was emptied: an older lookup must not bring it back.
            const id = ++lookupId;

            if (!alive) {
                return;
            }

            if (!isEmpty(value)) {
                const missing = toList(value).filter((item) => !this.hasOption(item) && !unavailable.has(toKey(item)));

                if (missing.length && this.serverAnswered) {
                    missing.forEach((item) => unavailable.add(toKey(item)));
                } else if (missing.length) {
                    let options = null;

                    try {
                        options = await this.$wire.baseMapWithIds(missing);
                    } catch (error) {
                        console.error('[wire-tomselect] Could not load options for the selected value.', error);
                    }

                    if (!alive || id !== lookupId) {
                        return;
                    }

                    if (Array.isArray(options)) {
                        select.addOptions(copy(options));
                        missing.filter((item) => !this.hasOption(item)).forEach((item) => unavailable.add(toKey(item)));
                    }
                }
            }

            this.applyValue(value, true);
        },

        restoreDefaults() {
            failed = false;

            if (!searched) {
                return;
            }

            searched = false;
            // Lets the same term be searched again after reopening.
            select.lastValue = '';
            this.showDefaults();
        },

        /**
         * clearOptions() keeps the selected options.
         */
        showDefaults() {
            select.clearOptions();
            select.addOptions(copy(defaults));
            select.refreshOptions(false);
        },

        setDisabled(disabled) {
            if (disabled === true || disabled === 1 || disabled === 'true' || disabled === '1') {
                select?.disable();
            } else {
                select?.enable();
            }
        },

        setFromPayload(payload) {
            changeId++;

            if (payload && typeof payload === 'object' && !Array.isArray(payload) && 'value' in payload) {
                if (payload.options) {
                    select.addOptions(copy(toList(payload.options)));
                }

                this.applyValue(payload.value);

                return;
            }

            this.applyValue(payload);
        },

        /**
         * Usually the parent has emptied the property as well. Wait for that value to arrive, so
         * the browser does not send the same change back in another request.
         */
        reset() {
            const id = ++changeId;
            const before = fingerprint(this.$wire.value);

            this.$nextTick(() => {
                const value = this.$wire.value;

                // A value assigned or pushed in the same response wins over the reset.
                if (alive && id === changeId && (isEmpty(value) || fingerprint(value) === before)) {
                    this.applyValue(null, isEmpty(value));
                }
            });
        },

        /**
         * Whether the dropdown belongs to the given Livewire component. Without one, every dropdown matches.
         */
        isInside(componentId) {
            return !componentId || this.$root.closest(`[wire\\:id="${componentId}"]`) !== null;
        },

        showError(messages) {
            if (messages) {
                this.error = Array.isArray(messages) ? messages[0] : messages;
            }
        },
    };
};

const register = () => window.Alpine.data('wireTomselect', wireTomselect);

document.addEventListener('alpine:init', register);

// The script arrived after Livewire started: register now and set up the dropdowns that were skipped.
const skipped = window.Alpine ? [...document.querySelectorAll('[x-data^="wireTomselect("]')].filter((el) => el._x_dataStack) : [];

if (skipped.length) {
    register();
    skipped.forEach((el) => {
        window.Alpine.destroyTree(el);
        window.Alpine.initTree(el);
    });
}
