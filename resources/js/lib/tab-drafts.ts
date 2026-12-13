import { usePage } from '@inertiajs/vue3';
import type { SharedProps } from '@/types';

function scope(page: SharedProps) {
    const user = page.auth?.user;
    return user && page.auth.draft_scope
        ? [
              'sf.draft',
              page.auth.draft_scope,
              user.company_id,
              user.id,
              '',
          ].join(':')
        : null;
}
export function draftPrefix() {
    const page = usePage<SharedProps>().props;
    const prefix = scope(page) ?? 'sf.draft:' + crypto.randomUUID() + ':';
    return prefix + (String(page.active_store?.id ?? 'all') + ':');
}
export function clearExpiredDrafts(page: SharedProps) {
    const prefix = scope(page);
    try {
        for (const key of Object.keys(sessionStorage)) {
            if (
                key.startsWith('bank-review-') ||
                (key.startsWith('sf.draft:') &&
                    (!prefix || !key.startsWith(prefix)))
            )
                sessionStorage.removeItem(key);
        }
    } catch {
        /* Storage is optional on shared terminals. */
    }
}
