import type { Config as ZiggyConfig } from 'ziggy-js';

export type LimitedUserSection =
    | 'incoming'
    | 'consumption'
    | 'statements'
    | 'inventory_counts'
    | 'shifts'
    | 'attendance'
    | 'checklists'
    | 'recipes'
    | 'gift_vouchers';

export interface AuthUser {
    company_id?: number;
    id: number;
    email: string;
    locale: string;
    company_slack_channel: string | null;
    email_verified_at: string | null;
    is_admin: boolean;
    assigned_store_id: number | null;
    enabled_sections: LimitedUserSection[];
}

export interface StoreOption {
    id: number;
    name: string;
    is_warehouse: boolean;
}

export interface AppMeta {
    name: string;
    locale: string;
    locales: string[];
    assistant_enabled: boolean;
}

export interface FlashProps {
    success: string | null;
    error: string | null;
}

export interface SharedProps {
    [key: string]: unknown;

    app: AppMeta;
    auth: {
        user: AuthUser | null;
        draft_scope?: string | null;
    };
    active_store: StoreOption | null;
    available_stores: StoreOption[];
    flash: FlashProps;
    errors: Record<string, string>;
    ziggy: ZiggyConfig & { location: string };
}

declare global {
    interface Window {
        // The params type is intentionally permissive: ziggy's
        // RouteParams is generic over the route name and we want
        // call sites to stay free of casts.
        route: (
            name: string,
            params?:
                | Record<string, string | number | boolean | null>
                | string
                | number,
            absolute?: boolean,
        ) => string;
    }
}
