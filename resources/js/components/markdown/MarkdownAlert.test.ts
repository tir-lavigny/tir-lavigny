import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

import MarkdownAlert from './MarkdownAlert.vue';

describe('MarkdownAlert.vue', () => {
    it('renders the title and description slots with a variant icon', () => {
        const wrapper = mount(MarkdownAlert, {
            props: { variant: 'warning' },
            slots: { title: 'Attention', description: 'Texte important' },
        });

        expect(wrapper.find('[role="alert"]').exists()).toBe(true);
        expect(wrapper.text()).toContain('Attention');
        expect(wrapper.text()).toContain('Texte important');
        expect(wrapper.find('svg').exists()).toBe(true);
    });

    it('falls back to the default slot when no description is provided', () => {
        const wrapper = mount(MarkdownAlert, {
            props: { variant: 'info' },
            slots: { default: 'Contenu par défaut' },
        });

        expect(wrapper.text()).toContain('Contenu par défaut');
        expect(wrapper.find('h5').exists()).toBe(false);
    });
});
