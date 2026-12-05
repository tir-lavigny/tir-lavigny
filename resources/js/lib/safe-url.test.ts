import { describe, expect, it } from 'vitest';

import { safeUrl } from './safe-url';

describe('safeUrl', () => {
    it('allows internal and standard protocols', () => {
        expect(safeUrl('/guide/safety')).toBe('/guide/safety');
        expect(safeUrl('./first-session')).toBe('./first-session');
        expect(safeUrl('#section')).toBe('#section');
        expect(safeUrl('https://tir-lavigny.ch/')).toBe('https://tir-lavigny.ch/');
        expect(safeUrl('mailto:contact@tir-lavigny.ch')).toBe('mailto:contact@tir-lavigny.ch');
        expect(safeUrl('tel:+41215551234')).toBe('tel:+41215551234');
    });

    it('rejects dangerous protocols', () => {
        expect(safeUrl('javascript:alert(1)')).toBeUndefined();
        expect(safeUrl('JAVASCRIPT:alert(1)')).toBeUndefined();
        expect(safeUrl('java\nscript:alert(1)')).toBeUndefined();
        expect(safeUrl('vbscript:msgbox(1)')).toBeUndefined();
        expect(safeUrl('file:///etc/passwd')).toBeUndefined();
        expect(safeUrl('blob:https://example.com/id')).toBeUndefined();
        expect(safeUrl('custom:payload')).toBeUndefined();
    });

    it('only allows raster data images when requested', () => {
        expect(safeUrl('data:image/png;base64,abc')).toBeUndefined();
        expect(safeUrl('data:image/png;base64,abc', { allowDataImage: true })).toBe('data:image/png;base64,abc');
        expect(safeUrl('data:image/svg+xml;base64,abc', { allowDataImage: true })).toBeUndefined();
    });
});
