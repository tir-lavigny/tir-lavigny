import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

import { contactHref } from '@/lib/utils';
import MarkdownContactButton from './MarkdownContactButton.vue';

describe('MarkdownContactButton.vue', () => {
    it('renders the obfuscated contact link with a mail icon', () => {
        const wrapper = mount(MarkdownContactButton, {
            slots: { default: 'Écrire à la société' },
        });

        const link = wrapper.find('a');

        expect(link.attributes('href')).toBe(contactHref);
        expect(link.text()).toContain('Écrire à la société');
        expect(link.find('svg').exists()).toBe(true);
    });

    it('uses a default label when no slot is provided', () => {
        const wrapper = mount(MarkdownContactButton);

        expect(wrapper.text()).toContain('Contacter la société par e-mail');
    });
});
