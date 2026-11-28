import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig, lazyPlugins } from 'vite-plus';

// Hostname Caddy serves (compose.yaml APP_HOST). HMR is desktop-only (see `make phone`).
const devHost = process.env.APP_HOST ?? 'localhost';

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                    // Needs the optional "fontaine" package; off to keep the
                    // dependency list small (silences a dev-server warning).
                    optimizedFallbacks: false,
                }),
            ],
        }),
        inertia(),
        tailwindcss(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        wayfinder({
            formVariants: true,
            // Defaults plus module route files (app/Modules/*/routes.php), so adding a
            // route in a module regenerates the typed routes while `make dev` runs.
            patterns: [
                'routes/**/*.php',
                'app/**/Http/**/*.php',
                'app/Modules/*/routes.php',
            ],
        }),
    ]),
    // Vite runs inside the `app` container; browsers reach it through Caddy at
    // https://localhost:5173 (docs/development/docker.md).
    server: {
        host: '0.0.0.0', // reachable by the webserver container
        port: 5173,
        strictPort: true,
        origin: `https://${devHost}:5173`, // asset URLs Laravel writes into pages
        // Pages live at https://localhost (port 443) and load modules from :5173, a
        // different origin: the browser only runs them if CORS allows the page origin.
        cors: { origin: [`https://${devHost}`] },
        hmr: {
            host: devHost,
            protocol: 'wss',
            clientPort: 5173,
        },
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
            ],
        },
    },
    lint: {
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            // Docs and infrastructure files are hand-formatted (see .editorconfig).
            '**/*.md',
            'compose.yaml',
            '.github/**',
            'composer.json',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});
