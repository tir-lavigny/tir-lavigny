import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import MarkdownContent from './MarkdownContent.vue';
import MarkdownHeading from './MarkdownHeading.vue';

const { toastSuccess } = vi.hoisted(() => ({ toastSuccess: vi.fn() }));

vi.mock('vue-sonner', () => ({
    toast: { success: toastSuccess, error: vi.fn() },
}));

describe('MarkdownHeading.vue', () => {
    let writeText: ReturnType<typeof vi.fn>;

    beforeEach(() => {
        writeText = vi.fn().mockResolvedValue(undefined);
        Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
    });

    afterEach(() => {
        window.history.replaceState(null, '', '/guide/glossary');
        toastSuccess.mockReset();
    });

    it('renders the original heading level with a copy link button', () => {
        const wrapper = mount(MarkdownHeading, {
            props: { id: 'detente', __node: ['h4', { id: 'detente' }, 'Détente'] },
            slots: { default: 'Détente' },
        });

        expect(wrapper.find('h4#detente').exists()).toBe(true);
        expect(wrapper.find('[data-test="copy-heading-link"]').exists()).toBe(true);
    });

    it('does not offer a link for headings outside h2 to h4', () => {
        const wrapper = mount(MarkdownHeading, {
            props: { id: 'titre', __node: ['h5', { id: 'titre' }, 'Titre'] },
            slots: { default: 'Titre' },
        });

        expect(wrapper.find('h5').exists()).toBe(true);
        expect(wrapper.find('[data-test="copy-heading-link"]').exists()).toBe(false);
    });

    it('copies the heading url, updates the hash and highlights the heading', async () => {
        window.history.replaceState(null, '', '/guide/glossary');

        const wrapper = mount(MarkdownHeading, {
            props: { id: 'detente', __node: ['h4', { id: 'detente' }, 'Détente'] },
            slots: { default: 'Détente' },
            attachTo: document.body,
        });

        await wrapper.find('[data-test="copy-heading-link"]').trigger('click');
        await flushPromises();

        expect(writeText).toHaveBeenCalledWith(`${window.location.origin}/guide/glossary#detente`);
        expect(toastSuccess).toHaveBeenCalled();
        expect(window.location.hash).toBe('#detente');
        expect(wrapper.find('h4').classes()).toContain('anchor-highlight');

        wrapper.unmount();
    });

    it('highlights the heading targeted by the url when the content renders', async () => {
        window.history.replaceState(null, '', '/guide/glossary#detente');

        const wrapper = mount(MarkdownContent, {
            props: { content: '#### Culasse\n\nTexte\n\n#### Détente\n\nTexte' },
            attachTo: document.body,
        });

        await flushPromises();

        expect(wrapper.find('h4#detente').classes()).toContain('anchor-highlight');
        expect(wrapper.find('h4#culasse').classes()).not.toContain('anchor-highlight');

        wrapper.unmount();
    });
});
