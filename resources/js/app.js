import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';

const OPTIONAL_FONT_URL = 'https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700;800&display=swap';
const OPTIONAL_FONT_TIMEOUT_MS = 4000;

function loadOptionalFont() {
    const stylesheet = document.createElement('link');
    let settled = false;
    let timeout;

    const finish = (loaded) => {
        if (settled) return;
        settled = true;
        window.clearTimeout(timeout);
        if (!loaded) stylesheet.remove();
    };

    stylesheet.rel = 'stylesheet';
    stylesheet.href = OPTIONAL_FONT_URL;
    stylesheet.crossOrigin = 'anonymous';
    stylesheet.onload = () => finish(true);
    stylesheet.onerror = () => finish(false);

    timeout = window.setTimeout(() => finish(false), OPTIONAL_FONT_TIMEOUT_MS);
    document.head.appendChild(stylesheet);
}

function scheduleOptionalFont() {
    const loadWhenIdle = () => {
        if ('requestIdleCallback' in window) {
            window.requestIdleCallback(loadOptionalFont, { timeout: 1500 });
        } else {
            window.setTimeout(loadOptionalFont, 0);
        }
    };

    if (document.readyState === 'complete') {
        loadWhenIdle();
    } else {
        window.addEventListener('load', loadWhenIdle, { once: true });
    }
}

createInertiaApp({
    resolve: (name) =>
        resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob('./Pages/**/*.vue')),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);

        scheduleOptionalFont();
    },
});
