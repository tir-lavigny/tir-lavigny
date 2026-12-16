import type { VisitOptions } from '@inertiajs/core';

/**
 * Keep the scroll position when a mutation (POST, PUT, PATCH, DELETE) lands back on the page it was sent from.
 *
 * Inertia scrolls to the top after every visit by default, which loses the user's place in lists.
 * An explicit `preserveScroll` on the visit still wins, and landing on another page still starts at the top.
 */
export function keepScrollOnSamePage(options: VisitOptions, currentComponent: string | undefined): VisitOptions {
    const isMutation = (options.method ?? 'get').toLowerCase() !== 'get';

    if (!isMutation || options.preserveScroll !== undefined) {
        return {};
    }

    return { preserveScroll: (page) => page.component === currentComponent };
}
