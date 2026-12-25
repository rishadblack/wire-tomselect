# Changelog

All notable changes to `WireTomselect` will be documented in this file.

## 1.1.9 - 2026-12-25

### Security

- The browser could change the configuration of a dropdown, by calling methods such as `setLabelField()` or by writing properties such as `label_field`. On a dropdown that does not set the field itself in `configure()`, a crafted request could show or search any column of the rows returned by `builder()`. See [GHSA-qpj4-mxg9-22pw](https://github.com/rishadblack/wire-tomselect/security/advisories/GHSA-qpj4-mxg9-22pw).
- The browser can now only call `searchBuilder()`, `baseMap()` and `baseMapWithId()`, and only write `value` and `data`. Methods and properties that you add to a subclass are not affected.
- Change `livewire.release_token` when you deploy, if your Livewire version has that setting. Pages opened before the upgrade otherwise keep settings that were already changed.

## Version 1.0

### Added
- Everything
