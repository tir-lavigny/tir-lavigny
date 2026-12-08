import { describe, expect, it } from 'vitest';

import { getDocument, getDocuments } from './index';

describe('newcomer guide content loader', () => {
    it('loads the guide index at the empty slug', () => {
        const document = getDocument('');

        expect(document?.slug).toBe('');
        expect(document?.title).not.toBe('Untitled');
        expect(document?.content).not.toContain('---');
    });

    it('loads a nested document', () => {
        const document = getDocument('safety');

        expect(document?.title).toBeTruthy();
        expect(document?.content).toContain('quatre règles');
    });

    it('normalizes surrounding slashes', () => {
        expect(getDocument('/safety/')?.slug).toBe('safety');
    });

    it('returns undefined for an unknown slug', () => {
        expect(getDocument('does-not-exist')).toBeUndefined();
    });

    it('loads every markdown document', () => {
        const slugs = getDocuments().map((document) => document.slug);

        expect(slugs).toContain('');
        expect(slugs).toContain('safety');
        expect(slugs).toContain('becoming-independent/competitions/rankings');
    });
});
