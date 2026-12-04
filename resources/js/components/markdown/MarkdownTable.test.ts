import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

import MarkdownTable from './MarkdownTable.vue';

describe('MarkdownTable.vue', () => {
    it('wraps the table in a horizontal scroll container', () => {
        const wrapper = mount(MarkdownTable, {
            slots: {
                default: '<tbody><tr><td>Valeur</td></tr></tbody>',
            },
        });

        expect(wrapper.find('div.overflow-x-auto').exists()).toBe(true);
        expect(wrapper.find('table').text()).toBe('Valeur');
    });
});
