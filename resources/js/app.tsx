import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';
import { initializeTheme } from './hooks/use-appearance';
import { flushCacheOnBusinessChange } from './lib/business-cache';
import { registerServiceWorker } from './lib/pwa';

declare global {
    const route: typeof routeFn;
}

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
    setup({ el, App, props }) {
        const root = createRoot(el);

        root.render(<App {...props} />);
    },
    progress: {
        color: '#10CFC3',
    },
});

// This will set light / dark mode on load...
initializeTheme();

// Stops prefetched pages from showing the previous business after a switch.
flushCacheOnBusinessChange();

// Makes Estymate installable on phones and desktops (see public/sw.js).
registerServiceWorker();
