import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import TwoFactorRecoveryCodes from './TwoFactorRecoveryCodes.vue';

class FakeClipboardItem {
    constructor(public readonly items: Record<string, unknown>) {}
}

const recoveryCodes = ['aaaa-1111', 'bbbb-2222', 'cccc-3333'];

describe('TwoFactorRecoveryCodes.vue', () => {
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
        vi.restoreAllMocks();
        Reflect.deleteProperty(URL, 'createObjectURL');
        Reflect.deleteProperty(URL, 'revokeObjectURL');
    });

    const buttonWithText = (wrapper: ReturnType<typeof mount>, text: string) => {
        const button = wrapper.findAll('button').find((candidate) => candidate.text().includes(text));
        if (!button) {
            throw new Error(`No button with text "${text}"`);
        }

        return button;
    };

    it('lists every recovery code', () => {
        const wrapper = mount(TwoFactorRecoveryCodes, { props: { recoveryCodes } });

        expect(wrapper.findAll('[data-test="two-factor-recovery-codes"] li').map((item) => item.text())).toEqual(recoveryCodes);
    });

    it('copies all the codes at once', async () => {
        const wrapper = mount(TwoFactorRecoveryCodes, { props: { recoveryCodes } });
        // Let useClipboard resolve the clipboard-write permission before copying.
        await flushPromises();

        await buttonWithText(wrapper, 'Copier').trigger('click');
        await flushPromises();

        expect(write).toHaveBeenCalledOnce();
        const [[clipboardItem]] = write.mock.calls[0] as [[FakeClipboardItem]];
        const copiedText = clipboardItem.items['text/plain'] as string;
        recoveryCodes.forEach((code) => expect(copiedText).toContain(code));
        expect(buttonWithText(wrapper, 'Copiés').exists()).toBe(true);
    });

    it('downloads the codes as a text file', async () => {
        const createObjectURL = vi.fn().mockReturnValue('blob:recovery-codes');
        const revokeObjectURL = vi.fn();
        // jsdom implements neither function; they are removed again after each test.
        Object.defineProperty(URL, 'createObjectURL', { value: createObjectURL, configurable: true });
        Object.defineProperty(URL, 'revokeObjectURL', { value: revokeObjectURL, configurable: true });
        const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});
        const wrapper = mount(TwoFactorRecoveryCodes, { props: { recoveryCodes } });

        await buttonWithText(wrapper, 'Télécharger').trigger('click');

        const blob = createObjectURL.mock.calls[0][0] as Blob;
        const downloadedText = await blob.text();
        recoveryCodes.forEach((code) => expect(downloadedText).toContain(code));
        const link = click.mock.instances[0] as unknown as HTMLAnchorElement;
        expect(link.download).toBe('codes-de-recuperation-2fa.txt');
        expect(revokeObjectURL).toHaveBeenCalledWith('blob:recovery-codes');
    });
});
