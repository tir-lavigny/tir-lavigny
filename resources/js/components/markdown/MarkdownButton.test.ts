import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

import MarkdownButton from './MarkdownButton.vue';

describe('MarkdownButton.vue', () => {
    it('renders an internal link with an icon', () => {
        const wrapper = mount(MarkdownButton, {
            props: { href: '/guide/safety', icon: 'arrow-right' },
            slots: { default: 'Lire la suite' },
        });

        const link = wrapper.find('a');

        expect(link.attributes('href')).toBe('/guide/safety#guide-content');
        expect(link.text()).toContain('Lire la suite');
        expect(wrapper.find('svg').exists()).toBe(true);
    });

    it('opens external links in a new tab', () => {
        const wrapper = mount(MarkdownButton, {
            props: { href: 'https://example.com' },
            slots: { default: 'Site externe' },
        });

        const link = wrapper.find('a');

        expect(link.attributes('href')).toBe('https://example.com');
        expect(link.attributes('target')).toBe('_blank');
        expect(link.attributes('rel')).toBe('noopener noreferrer');
    });

    it('renders a plain button without href', () => {
        const wrapper = mount(MarkdownButton, {
            slots: { default: 'Action' },
        });

        expect(wrapper.find('button').text()).toContain('Action');
    });

    it('drops unsafe button links', () => {
        const wrapper = mount(MarkdownButton, {
            props: { href: 'javascript:alert(1)' },
            slots: { default: 'Action dangereuse' },
        });

        expect(wrapper.find('a').exists()).toBe(false);
        expect(wrapper.find('button').text()).toContain('Action dangereuse');
    });
});
