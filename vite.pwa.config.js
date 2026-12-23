import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';
import { VitePWA } from 'vite-plugin-pwa';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const pkg = JSON.parse(readFileSync(resolve(__dirname, 'package.json'), 'utf8'));
const appVersion = process.env.PWA_VERSION || pkg.version || '1.0.0';
const buildTime = new Date().toISOString();

export default defineConfig({
    root: resolve(__dirname, 'resources/pwa'),
    base: '/build/pwa/',
    publicDir: resolve(__dirname, 'resources/pwa/public'),
    define: {
        __APP_VERSION__: JSON.stringify(appVersion),
        __BUILD_TIME__: JSON.stringify(buildTime),
    },
    plugins: [
        vue(),
        tailwindcss(),
        VitePWA({
            strategies: 'injectManifest',
            srcDir: 'src',
            filename: 'sw.js',
            injectRegister: false,
            devOptions: {
                enabled: false,
            },
            injectManifest: {
                globPatterns: ['**/*.{js,css,html,svg,png,ico,woff2}'],
                modifyURLPrefix: {
                    '': '/build/pwa/',
                },
                maximumFileSizeToCacheInBytes: 5 * 1024 * 1024,
            },
            manifest: {
                name: 'Sanidad Bucarelia · Recolectores',
                short_name: 'Bucarelia',
                description: 'Aplicación de campo para consultar y llenar formularios sin conexión.',
                lang: 'es',
                id: '/app/',
                start_url: '/app/',
                scope: '/app/',
                display: 'standalone',
                orientation: 'portrait',
                theme_color: '#12291B',
                background_color: '#EAF6EE',
                icons: [
                    {
                        src: '/build/pwa/icons/icon-192.png',
                        sizes: '192x192',
                        type: 'image/png',
                        purpose: 'any',
                    },
                    {
                        src: '/build/pwa/icons/icon-512.png',
                        sizes: '512x512',
                        type: 'image/png',
                        purpose: 'any',
                    },
                    {
                        src: '/build/pwa/icons/icon-maskable-512.png',
                        sizes: '512x512',
                        type: 'image/png',
                        purpose: 'maskable',
                    },
                ],
            },
        }),
    ],
    resolve: {
        alias: {
            '@pwa': resolve(__dirname, 'resources/pwa/src'),
            '@shared': resolve(__dirname, 'resources/js'),
        },
    },
    build: {
        outDir: resolve(__dirname, 'public/build/pwa'),
        emptyOutDir: true,
        target: 'es2020',
    },
});
