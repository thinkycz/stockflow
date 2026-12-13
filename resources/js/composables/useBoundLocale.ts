import { usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { isSupportedLocale, setActiveLocale, loadLocale } from '@/i18n';
import type { SupportedLocale } from '@/i18n';
import type { SharedProps } from '@/types';

/**
 * Bind the active vue-i18n locale to the locale shared by the
 * server (`app.locale` from `SetPreferredLanguageMiddleware`, or
 * the logged-in user's preferred locale). When the user changes their
 * locale in settings and Inertia re-renders, the watcher picks up the
 * new value and updates the i18n instance so the UI strings flip without
 * a hard reload.
 */
export function useBoundLocale(): void {
    const i18n = useI18n();
    const page = usePage<SharedProps>();

    const requestedLocale = computed<SupportedLocale>(() => {
        const user = page.props.auth?.user?.locale;
        const app = page.props.app?.locale;
        const raw = user ?? app ?? 'en';
        return isSupportedLocale(raw) ? raw : 'en';
    });

    watch(
        requestedLocale,
        async (next, _, onCleanup) => {
            let cancelled = false;
            onCleanup(() => {
                cancelled = true;
            });
            if (!i18n.availableLocales.includes(next)) {
                const data = await loadLocale(next);
                if (cancelled) return;
                if (!data) {
                    i18n.locale.value = 'en';
                    setActiveLocale('en');
                    return;
                }
                i18n.setLocaleMessage(next, data);
            }
            i18n.locale.value = next;
            setActiveLocale(next);
        },
        { immediate: true },
    );
}
