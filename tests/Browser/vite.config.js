import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';

const path = (relative) => fileURLToPath(new URL(relative, import.meta.url));

export default defineConfig({
    build: {
        outDir: path('./dist'),
        emptyOutDir: true,
        lib: {
            entry: path('../../resources/js/wire-tomselect-all.js'),
            formats: ['es'],
            fileName: () => 'wire-tomselect.js',
        },
    },
});
