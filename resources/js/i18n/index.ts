import { createI18n } from 'vue-i18n';
import en from './en.json';

export const SUPPORTED_LOCALES = ['en', 'cs', 'sk'] as const;

export type SupportedLocale = (typeof SUPPORTED_LOCALES)[number];

let activeLocale: SupportedLocale = 'en';

export function setActiveLocale(locale: SupportedLocale): void {
    activeLocale = locale;
}

export function getIntlLocale(): 'cs-CZ' | 'sk-SK' | 'en-GB' {
    const locales: Record<SupportedLocale, 'cs-CZ' | 'sk-SK' | 'en-GB'> = {
        cs: 'cs-CZ',
        sk: 'sk-SK',
        en: 'en-GB',
    };

    return locales[activeLocale];
}

export function isSupportedLocale(value: string): value is SupportedLocale {
    return (SUPPORTED_LOCALES as readonly string[]).includes(value);
}

const messages: Partial<Record<SupportedLocale, typeof en>> = { en };
export async function loadLocale(locale: SupportedLocale) {
    const cached = messages[locale];
    if (cached) return cached;
    const load = () =>
        locale === 'cs' ? import('./cs.json') : import('./sk.json');
    try {
        const data = (await load().catch(load)).default;
        messages[locale] = data;
        return data;
    } catch {
        return null;
    }
}

export type MessageSchema = typeof en;

export function createAppI18n(locale: string) {
    setActiveLocale(isSupportedLocale(locale) ? locale : 'en');
    return createI18n<[MessageSchema], SupportedLocale>({
        legacy: false,
        locale: isSupportedLocale(locale) ? locale : 'en',
        fallbackLocale: 'en',
        messages: messages as Record<SupportedLocale, MessageSchema>,
    });
}
