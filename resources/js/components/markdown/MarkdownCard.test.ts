import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

import MarkdownCard from './MarkdownCard.vue';

describe('MarkdownCard.vue', () => {
    it('renders every slotted card component', () => {
        const wrapper = mount(MarkdownCard, {
            slots: {
                title: 'Première visite',
                description: 'Préparez votre venue',
                action: 'Nouveau',
                default: 'Contenu de la carte',
                footer: 'Pied de carte',
            },
        });

        expect(wrapper.find('[data-slot="card"]').exists()).toBe(true);
        expect(wrapper.find('[data-slot="card-header"]').exists()).toBe(true);
        expect(wrapper.find('[data-slot="card-title"]').text()).toBe('Première visite');
        expect(wrapper.find('[data-slot="card-description"]').text()).toBe('Préparez votre venue');
        expect(wrapper.find('[data-slot="card-action"]').text()).toBe('Nouveau');
        expect(wrapper.find('[data-slot="card-content"]').text()).toBe('Contenu de la carte');
        expect(wrapper.find('[data-slot="card-footer"]').text()).toBe('Pied de carte');
    });
});
