import { describe, expect, it } from 'vitest';

import type { GuideDocument } from '@/contents/newcomers/index';
import { highlightText, normalizeSearch, plainText, searchableText, searchGuide } from './guide-search';

const document: GuideDocument = {
    slug: 'safety',
    title: 'Les règles de sécurité',
    description: 'Consignes à respecter au stand',
    order: 40,
    content: [
        '## Toutes les armes sont chargées',
        '',
        '::alert{variant="warning"}',
        '#title',
        'Attention',
        '#description',
        'Ne jamais pointer le canon.',
        '::',
        '',
        '[Consulter le règlement](/guide/safety)',
    ].join('\n'),
};

describe('guide search text helpers', () => {
    it('strips markdown and MDC syntax from content', () => {
        const text = plainText(document.content);

        expect(text).toContain('Toutes les armes sont chargées');
        expect(text).toContain('Ne jamais pointer le canon.');
        expect(text).toContain('Consulter le règlement');
        expect(text).not.toContain('::alert');
        expect(text).not.toContain('](');
    });

    it('builds an accent-insensitive searchable string', () => {
        const text = searchableText(document);

        expect(text).toContain('les regles de securite');
        expect(text).toContain('ne jamais pointer le canon');
        expect(normalizeSearch('SÉCURITÉ')).toBe('securite');
    });

    it('ranks title matches above content matches and limits results', () => {
        const documents: GuideDocument[] = [
            {
                slug: 'glossary',
                title: 'Glossaire',
                description: 'Définitions',
                order: 90,
                content: 'La sécurité est importante.',
            },
            document,
            {
                slug: 'other',
                title: 'Autre page',
                description: 'Sans rapport',
                order: 10,
                content: 'Aucun mot-clé ici.',
            },
        ];

        const results = searchGuide(documents, 'securite');

        expect(results[0]?.document.slug).toBe('safety');
        expect(results).toHaveLength(2);
    });

    it('returns suggestions for an empty query', () => {
        const documents = Array.from({ length: 8 }, (_, index) => ({
            slug: `doc-${index}`,
            title: `Document ${index}`,
            order: index,
            content: '',
        }));

        expect(searchGuide(documents, '').length).toBe(6);
    });

    it('tolerates plural forms and small typos', () => {
        expect(searchGuide([document], 'regle de')[0]?.document.slug).toBe('safety');
        expect(searchGuide([document], 'regles de')[0]?.document.slug).toBe('safety');
        expect(searchGuide([document], 'regle de securite')[0]?.document.slug).toBe('safety');
        expect(searchGuide([document], 'regel de securite')[0]?.document.slug).toBe('safety');
        expect(searchGuide([document], 'zzzzzz')).toEqual([]);
    });

    it('marks matched words in the title', () => {
        const result = searchGuide([document], 'regle de')[0];
        const highlighted = result.title
            .filter((segment) => segment.match)
            .map((segment) => segment.text)
            .join('');

        expect(highlighted).toContain('règles');
        expect(highlighted).toContain('de');
    });

    it('builds a highlighted snippet for content-only matches', () => {
        const contentOnly: GuideDocument = {
            slug: 'other',
            title: 'Autre page',
            description: 'Sans rapport',
            order: 10,
            content: 'La sécurité est une priorité absolue dans la pratique du tir.',
        };

        const result = searchGuide([contentOnly], 'securite')[0];

        expect(result.snippet).not.toBeNull();
        expect(result.snippet?.some((segment) => segment.match && segment.text.includes('sécurité'))).toBe(true);
    });

    it('does not match short stopwords inside longer words', () => {
        const guideOnly = highlightText('Guide', ['de']);
        const withStopword = highlightText('Guide de sécurité', ['de']);

        expect(guideOnly.some((segment) => segment.match)).toBe(false);
        expect(
            withStopword
                .filter((segment) => segment.match)
                .map((segment) => segment.text)
                .join(''),
        ).toBe('de');
    });
});
