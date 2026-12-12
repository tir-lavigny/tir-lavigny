import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import TwoFactorSecretKey from './TwoFactorSecretKey.vue';

class FakeClipboardItem {
    constructor(public readonly items: Record<string, unknown>) {}
}

describe('TwoFactorSecretKey.vue', () => {
    const write = vi.fn().mockResolvedValue(undefined);

    beforeEach(() => {
        vi.stubGlobal('ClipboardItem', FakeClipboardItem);
        Object.defineProperty(navigator, 'clipboard', { value: { write }, configurable: true });
        Object.defineProperty(navigator, 'permissions', {
            value: { query: vi.fn().mockResolvedValue(Object.assign(new EventTarget(), { state: 'granted' })) },
            configurable: true,
        });
    });

    afterEach(() => {
        write.mockClear();
        vi.unstubAllGlobals();
    });

    it('shows the secret key in readable blocks of four characters', () => {
        const wrapper = mount(TwoFactorSecretKey, { props: { secretKey: 'JBSWY3DPEHPK3PXP' } });

        const input = wrapper.get('[data-test="two-factor-secret-key"]').element as HTMLInputElement;

        expect(input.value).toBe('JBSW Y3DP EHPK 3PXP');
        expect(input.readOnly).toBe(true);
    });

    it('copies the raw secret key without spaces', async () => {
        const wrapper = mount(TwoFactorSecretKey, { props: { secretKey: 'JBSWY3DPEHPK3PXP' } });
        // Let useClipboard resolve the clipboard-write permission before copying.
        await flushPromises();

        await wrapper.get('[data-test="copy-two-factor-secret-key"]').trigger('click');
        await flushPromises();

        expect(write).toHaveBeenCalledOnce();
        const [[clipboardItem]] = write.mock.calls[0] as [[FakeClipboardItem]];
        expect(clipboardItem.items).toEqual({ 'text/plain': 'JBSWY3DPEHPK3PXP' });
        expect(wrapper.get('[data-test="copy-two-factor-secret-key"]').attributes('aria-label')).toBe('Clé copiée');
    });
});
