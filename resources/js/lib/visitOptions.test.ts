import type { Page } from '@inertiajs/core';
import { describe, expect, it } from 'vitest';
import { keepScrollOnSamePage } from './visitOptions';

const preservesScroll = (method: 'post' | 'put' | 'patch' | 'delete', from: string, to: string): boolean => {
    const { preserveScroll } = keepScrollOnSamePage({ method }, from);

    return (preserveScroll as (page: Page) => boolean)({ component: to } as Page);
};

describe('keepScrollOnSamePage', () => {
    it.each(['post', 'put', 'patch', 'delete'] as const)('keeps the scroll position when a %s returns to the same page', (method) => {
        expect(preservesScroll(method, 'Events/Index', 'Events/Index')).toBe(true);
    });

    it('starts at the top when a mutation lands on another page', () => {
        expect(preservesScroll('delete', 'Events/Show', 'Events/Index')).toBe(false);
    });

    it.each([true, false])('leaves an explicit preserveScroll of %s untouched', (preserveScroll) => {
        expect(keepScrollOnSamePage({ method: 'post', preserveScroll }, 'Events/Index')).toEqual({});
    });

    it('does not affect regular navigation', () => {
        expect(keepScrollOnSamePage({}, 'Events/Index')).toEqual({});
        expect(keepScrollOnSamePage({ method: 'get' }, 'Events/Index')).toEqual({});
    });
});
