import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import ResponsiveImage from './ResponsiveImage.vue';

describe('ResponsiveImage.vue', () => {
    it('builds a srcset from the versioned generated manifest', () => {
        const wrapper = mount(ResponsiveImage, {
            props: {
                src: '/images/hero.webp',
                alt: 'Hero',
                sizes: '100vw',
            },
        });

        expect(wrapper.attributes('src')).toMatch(/^\/images\/hero\.webp\?v=[a-f0-9]{12}$/);
        expect(wrapper.attributes('srcset')).toMatch(/\/images\/responsive\/hero-480-[a-f0-9]{12}\.webp 480w/);
        expect(wrapper.attributes('srcset')).toMatch(/\/images\/responsive\/hero-1920-[a-f0-9]{12}\.webp 1920w/);
        expect(wrapper.attributes('sizes')).toBe('100vw');
        expect(wrapper.attributes('width')).toBe('3840');
        expect(wrapper.attributes('height')).toBe('1321');
        expect(wrapper.attributes('loading')).toBe('lazy');
        expect(wrapper.attributes('fetchpriority')).toBe('auto');
    });

    it('includes the versioned original source width as a candidate', () => {
        const wrapper = mount(ResponsiveImage, {
            props: {
                src: '/images/tirMilitaire.webp',
                alt: 'Tirs militaires',
            },
        });

        expect(wrapper.attributes('src')).toMatch(/^\/images\/tirMilitaire\.webp\?v=[a-f0-9]{12}$/);
        expect(wrapper.attributes('srcset')).toMatch(/\/images\/tirMilitaire\.webp\?v=[a-f0-9]{12} 1200w/);
        expect(wrapper.attributes('width')).toBe('1200');
        expect(wrapper.attributes('height')).toBe('750');
    });

    it('falls back to a plain image when the source is not in the manifest', () => {
        const wrapper = mount(ResponsiveImage, {
            props: {
                src: '/images/unknown.webp',
                alt: 'Unknown',
            },
        });

        expect(wrapper.attributes('src')).toBe('/images/unknown.webp');
        expect(wrapper.attributes('srcset')).toBeUndefined();
        expect(wrapper.attributes('sizes')).toBeUndefined();
    });

    it('passes eager loading and high priority to the image', () => {
        const wrapper = mount(ResponsiveImage, {
            props: {
                src: '/images/hero.webp',
                alt: '',
                loading: 'eager',
                fetchpriority: 'high',
            },
        });

        expect(wrapper.attributes('loading')).toBe('eager');
        expect(wrapper.attributes('fetchpriority')).toBe('high');
    });
});
