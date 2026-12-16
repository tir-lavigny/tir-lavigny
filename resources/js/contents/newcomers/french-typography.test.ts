import { describe, expect, it } from 'vitest';

import { applyFrenchTypography } from './french-typography';
import { getDocument } from './index';

const NBSP = '\u00A0';
const NNBSP = '\u202F';

describe('applyFrenchTypography', () => {
    it('uses a non-breaking space before colons and a narrow one before ; ! ? and inside guillemets', () => {
        expect(applyFrenchTypography('Attention : prêt ? Oui ! Note ; « Groupe »')).toBe(
            `Attention${NBSP}: prêt${NNBSP}? Oui${NNBSP}! Note${NNBSP}; «${NNBSP}Groupe${NNBSP}»`,
        );
    });

    it('binds numbers to their unit', () => {
        expect(applyFrenchTypography('10 coups à 300 mètres pour 20 CHF, calibre 5,6 mm, 1 à 5')).toBe(
            `10${NBSP}coups à 300${NBSP}mètres pour 20${NBSP}CHF, calibre 5,6${NBSP}mm, 1 à 5`,
        );
    });

    it('keeps markdown syntax, urls and code untouched', () => {
        const markdown = ['::alert{variant="info"}', '[lien](https://example.ch/?a=1)', '`a : b`', '```', 'code : ici', '```'].join('\n');

        expect(applyFrenchTypography(markdown)).toBe(markdown);
    });

    it('applies to guide documents', () => {
        expect(getDocument('becoming-independent/reading-results')?.content).toContain(`Total 80 755**${NBSP}:`);
    });
});
