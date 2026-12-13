import './bootstrap';
import { clearExpiredDrafts } from './lib/tab-drafts';
import { router } from '@inertiajs/vue3';
import '../css/app.css';

import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, Fragment, h } from 'vue';
import type { DefineComponent } from 'vue';
import { route as ziggyRoute } from 'ziggy-js';
import { createAppI18n, isSupportedLocale, loadLocale } from './i18n';
import type { SharedProps } from './types';
import DialogHost from './components/ui/DialogHost.vue';

if (import.meta.env.PROD && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        void navigator.serviceWorker.register('/sw.js').catch((error) => {
            console.error(
                'Unable to register the Teacha service worker.',
                error,
            );
        });
    });
}

createInertiaApp({
    title: (title) => (title ? `${title} - Teacha` : 'Teacha'),
    resolve: (name) => {
        const pages = import.meta.glob<DefineComponent>('./pages/**/*.vue');
        const page = pages[`./pages/${name}.vue`];

        if (page === undefined) {
            throw new Error(`Page not found: ${name}`);
        }

        return page();
    },
    async setup({ el, App, props, plugin }) {
        const initial = props.initialPage.props as unknown as SharedProps;
        clearExpiredDrafts(initial);
        router.on('navigate', (event) =>
            clearExpiredDrafts(
                event.detail.page.props as unknown as SharedProps,
            ),
        );
        const userLocale = initial.auth?.user?.locale;
        const appLocale = initial.app?.locale;
        const requested = userLocale ?? appLocale ?? 'en';
        const locale = isSupportedLocale(requested) ? requested : 'en';

        // Make Ziggy's route() available globally with the shared
        // route data, so every page can call route('items.index')
        // instead of hardcoding '/items' (which silently breaks when
        // the route URI changes).
        if (initial.ziggy) {
            window.route = (
                name: string,
                params?:
                    | Record<string, string | number | boolean | null>
                    | string
                    | number,
                absolute?: boolean,
            ): string =>
                ziggyRoute(name, params as any, absolute, initial.ziggy);
        }

        const i18n = createAppI18n((await loadLocale(locale)) ? locale : 'en');

        // Expose route() to every component's template via
        // globalProperties so slots rendered by layouts still have
        // access to Ziggy's named-route helper.
        const app = createApp({
            render: () => h(Fragment, [h(App, props), h(DialogHost)]),
        })
            .use(plugin)
            .use(i18n);

        app.config.globalProperties.route = window.route;

        app.mount(el);
    },
    progress: {
        color: '#2563eb',
    },
});
