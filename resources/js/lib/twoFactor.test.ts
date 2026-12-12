import { describe, expect, it } from 'vitest';
import { formatSecretKey, recoveryCodesToText } from './twoFactor';

describe('formatSecretKey', () => {
    it('groups the secret key by blocks of four characters', () => {
        expect(formatSecretKey('JBSWY3DPEHPK3PXP')).toBe('JBSW Y3DP EHPK 3PXP');
    });

    it('keeps a shorter last block', () => {
        expect(formatSecretKey('ABCDEFGHIJ')).toBe('ABCD EFGH IJ');
    });

    it('ignores existing whitespace', () => {
        expect(formatSecretKey(' ABCD EFGH ')).toBe('ABCD EFGH');
    });
});

describe('recoveryCodesToText', () => {
    it('lists one recovery code per line under a title', () => {
        expect(recoveryCodesToText('Tir Lavigny', ['aaaa-bbbb', 'cccc-dddd'])).toBe(
            'Tir Lavigny – codes de récupération (authentification à deux facteurs)\n\naaaa-bbbb\ncccc-dddd\n',
        );
    });
});
