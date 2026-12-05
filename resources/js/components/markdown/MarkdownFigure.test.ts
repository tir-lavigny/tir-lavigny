import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

import MarkdownFigure from './MarkdownFigure.vue';

describe('MarkdownFigure.vue', () => {
    it('renders the image and caption', () => {
        const wrapper = mount(MarkdownFigure, {
            props: {
                src: '/images/stand-map.webp',
                alt: 'Plan du stand',
            },
            slots: {
                caption: 'Accès à la zone de tir.',
            },
        });

        expect(wrapper.find('img').attributes('src')).toBe('/images/stand-map.webp');
        expect(wrapper.find('img').attributes('alt')).toBe('Plan du stand');
        expect(wrapper.find('img').attributes('loading')).toBe('lazy');
        expect(wrapper.find('figcaption').text()).toBe('Accès à la zone de tir.');
    });

    it('omits the caption when no slot is provided', () => {
        const wrapper = mount(MarkdownFigure, {
            props: { src: '/images/stand-map.webp' },
        });

        expect(wrapper.find('figcaption').exists()).toBe(false);
    });

    it('rejects unsafe image sources', () => {
        const wrapper = mount(MarkdownFigure, {
            props: { src: 'javascript:alert(1)' },
        });

        expect(wrapper.find('img').exists()).toBe(false);
    });
});
