import { defineConfig } from 'vite'
import laravel, { refreshPaths } from 'laravel-vite-plugin'
import tailwindcss from '@tailwindcss/vite'
import sassGlobImports from 'vite-plugin-sass-glob-import';

export default defineConfig({
    // Tailwind runs as a Vite plugin. Do not search parent folders for a PostCSS config.
    css: { postcss: {} },
    plugins: [
        sassGlobImports(),
        tailwindcss(),
        laravel({
            input: [
                'resources/css/filament/admin/theme.css',
                'resources/scss/app.scss',
                'resources/js/app.js',
                'resources/css/site.css',
                'resources/js/site.js',
            ],
            refresh: [
                ...refreshPaths,
                'app/Filament/**',
                'app/Forms/Components/**',
                'app/Livewire/**',
                'app/Infolists/Components/**',
                'app/Providers/Filament/**',
                'app/Tables/Columns/**',
            ],
        }),
    ],
})
