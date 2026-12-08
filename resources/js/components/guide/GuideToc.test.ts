import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

import GuideToc from './GuideToc.vue';

describe('GuideToc.vue', () => {
    it('lists h2 and h3 headings with their generated ids', async () => {
        const wrapper = mount(GuideToc, {
            props: {
                content: ['## Première section', '', '### Sous-section', '', '## Deuxième section'].join('\n'),
            },
        });

        await flushPromises();

        const links = wrapper.findAll('a');

        expect(links).toHaveLength(3);
        expect(links[0].attributes('href')).toBe('#premiere-section');
        expect(links[1].attributes('href')).toBe('#sous-section');
        expect(links[2].attributes('href')).toBe('#deuxieme-section');
        expect(wrapper.text()).toContain('Première section');
    });
});
