/**
 * Reads the token from the cookie at call time: Laravel refreshes the cookie on every response, whereas
 * a token rendered in the page becomes stale once an Inertia login regenerates the session.
 */
export const xsrfToken = (): string | null => {
    const value = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1];

    return value ? decodeURIComponent(value) : null;
};
