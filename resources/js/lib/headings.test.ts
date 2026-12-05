import { describe, expect, it } from 'vitest';

import { extractHeadings } from './headings';

describe('extractHeadings', () => {
    it('extracts h2 and h3 headings with comark-compatible ids', () => {
        const headings = extractHeadings(['## Première section', '', '### Sous-section', '', '## Deuxième section'].join('\n'));

        expect(headings).toEqual([
            { id: 'premiere-section', text: 'Première section', depth: 2 },
            { id: 'sous-section', text: 'Sous-section', depth: 3 },
            { id: 'deuxieme-section', text: 'Deuxième section', depth: 2 },
        ]);
    });

    it('suffixes duplicate headings and ignores fenced code', () => {
        const headings = extractHeadings(['## Test', '## Test', '```md', '## Ignoré', '```'].join('\n'));

        expect(headings.map((heading) => heading.id)).toEqual(['test', 'test-1']);
    });

    it('strips inline markdown from heading text', () => {
        const headings = extractHeadings('## Les **règles** de [sécurité](/guide/safety)');

        expect(headings[0]).toEqual({
            id: 'les-regles-de-securite',
            text: 'Les règles de sécurité',
            depth: 2,
        });
    });
});
