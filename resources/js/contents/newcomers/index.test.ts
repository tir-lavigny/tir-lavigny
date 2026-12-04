import { describe, expect, it } from 'vitest';

import { getDocument, getDocuments } from './index';

describe('newcomer guide content loader', () => {
    it('loads the guide index at the empty slug', () => {
        const document = getDocument('');

        expect(document?.slug).toBe('');
        expect(document?.title).toBe('Guide du nouveau tireur');
        expect(document?.content).not.toContain('---');
    });

    it('loads a nested document', () => {
        const document = getDocument('safety/four-rules');

        expect(document?.title).toBe('Les quatre règles de sécurité');
        expect(document?.content).toContain('Les quatre règles');
    });

    it('normalizes surrounding slashes', () => {
        expect(getDocument('/safety/')?.slug).toBe('safety');
    });

    it('returns undefined for an unknown slug', () => {
        expect(getDocument('does-not-exist')).toBeUndefined();
    });

    it('loads every markdown document', () => {
        expect(getDocuments()).toHaveLength(4);
    });
});
