import { describe, expect, it } from 'vitest';

import { getDocument } from './index';
import { sortDefinitions } from './sort-definitions';

describe('sortDefinitions', () => {
    it('sorts term headings alphabetically within each section, ignoring accents', () => {
        const markdown = [
            '## Glossaire',
            '',
            'Introduction.',
            '',
            '### Matériel',
            '',
            '#### Magasin',
            '',
            'Réservoir.',
            '',
            '#### Détente',
            '',
            'Commande.',
            '',
            '#### Culasse',
            '',
            'Mécanisme.',
            '',
            'Deuxième paragraphe de culasse.',
            '',
            '### Cibles',
            '',
            '#### Cible A10',
            '',
            'Dix.',
            '',
            '#### Cible A5',
            '',
            'Cinq.',
            '',
        ].join('\n');

        expect(sortDefinitions(markdown)).toBe(
            [
                '## Glossaire',
                '',
                'Introduction.',
                '',
                '### Matériel',
                '',
                '#### Culasse',
                '',
                'Mécanisme.',
                '',
                'Deuxième paragraphe de culasse.',
                '',
                '#### Détente',
                '',
                'Commande.',
                '',
                '#### Magasin',
                '',
                'Réservoir.',
                '',
                '### Cibles',
                '',
                '#### Cible A5',
                '',
                'Cinq.',
                '',
                '#### Cible A10',
                '',
                'Dix.',
                '',
            ].join('\n'),
        );
    });

    it('sorts the glossary when the frontmatter opts in', () => {
        const content = getDocument('glossary')?.content ?? '';

        expect(content.indexOf('#### Culasse')).toBeLessThan(content.indexOf('#### Détente'));
        expect(content.indexOf('#### Détente')).toBeLessThan(content.indexOf('#### FASS 57'));
        expect(content.indexOf('#### FASS 57')).toBeLessThan(content.indexOf('#### FASS 90'));
    });
});
