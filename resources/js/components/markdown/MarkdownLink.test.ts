import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

import MarkdownLink from './MarkdownLink.vue';

describe('MarkdownLink.vue', () => {
    it('renders internal links through Inertia', () => {
        const wrapper = mount(MarkdownLink, {
            props: { href: '/guide/first-visit' },
            slots: { default: 'Première visite' },
        });

        expect(wrapper.find('a').attributes('href')).toBe('/guide/first-visit#guide-content');
        expect(wrapper.text()).toBe('Première visite');
    });

    it('keeps external links as plain anchors', () => {
        const wrapper = mount(MarkdownLink, {
            props: { href: 'https://tir-lavigny.ch/' },
            slots: { default: 'Site' },
        });

        expect(wrapper.find('a').attributes('href')).toBe('https://tir-lavigny.ch/');
    });

    it('keeps fragment links as plain anchors', () => {
        const wrapper = mount(MarkdownLink, {
            props: { href: '#section' },
            slots: { default: 'Section' },
        });

        expect(wrapper.find('a').attributes('href')).toBe('#section');
    });

    it('normalizes accented fragments', () => {
        const wrapper = mount(MarkdownLink, {
            props: { href: '#à-ton-arrivée' },
            slots: { default: 'À ton arrivée' },
        });

        expect(wrapper.find('a').attributes('href')).toBe('#a-ton-arrivee');
    });

    it('drops unsafe link protocols', () => {
        const wrapper = mount(MarkdownLink, {
            props: { href: 'javascript:alert(1)' },
            slots: { default: 'Lien dangereux' },
        });

        expect(wrapper.find('a').attributes('href')).toBeUndefined();
    });
});
