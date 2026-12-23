const runtime = typeof window !== 'undefined' ? window.__PWA_CONFIG__ || {} : {};

export const pwaConfig = {
    appName: runtime.appName || 'Sanidad Bucarelia',
    basePath: runtime.basePath || '',
    appPath: runtime.appPath || '/app',
    apiBase: runtime.apiBase || '/api/v1',
    swUrl: runtime.swUrl || '/app/sw.js',
    swScope: runtime.swScope || '/app/',
    manifestUrl: runtime.manifestUrl || '/app/manifest.webmanifest',
    version: typeof __APP_VERSION__ !== 'undefined' ? __APP_VERSION__ : '1.0.0',
    buildTime: typeof __BUILD_TIME__ !== 'undefined' ? __BUILD_TIME__ : new Date().toISOString(),
};
