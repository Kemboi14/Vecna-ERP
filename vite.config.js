import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                // Filament theme: compiles Tailwind classes used in module views (POS terminal, reports, PDFs previews).
                'resources/css/filament/app/theme.css',
            ],
            refresh: ['resources/views/**', 'modules/**/resources/views/**'],
        }),
    ],
});
