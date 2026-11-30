import { usePage } from '@inertiajs/vue3';

/**
 * URLs under the hidden admin path. They come from the server on every page
 * instead of from Wayfinder, so the real path is never compiled into the
 * public JS bundle and each server can use its own ADMIN_PATH.
 */
export type AuthRoutes = {
    login: string;
    loginStore: string;
    logout: string;
    recoveryCreate: string;
    recoveryStore: string;
    recoveryEdit: string;
    recoveryUpdate: string;
    confirmStore: string;
};

type Method = 'get' | 'post' | 'put';

export function authRoutes(): AuthRoutes {
    return usePage().props.authRoutes;
}

/** Same shape as Wayfinder's `.form()`, for `<Form v-bind>`. */
export function formFor(action: string, method: Method = 'post'): { action: string; method: 'get' | 'post' } {
    if (method === 'put') {
        return { action: `${action}?_method=PUT`, method: 'post' };
    }

    return { action, method };
}

/** Same shape as a Wayfinder route call, for `href` with a method. */
export function linkFor(url: string, method: Method = 'get'): { url: string; method: Method } {
    return { url, method };
}
