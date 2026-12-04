import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

import MarkdownContent from './MarkdownContent.vue';

describe('MarkdownContent.vue', () => {
    it('renders an alert component with title and description slots', async () => {
        const content = ['::alert{variant="warning"}', '#title', 'Attention', '#description', 'Texte important', '::'].join('\n');

        const wrapper = mount(MarkdownContent, {
            props: { content },
        });

        await flushPromises();

        expect(wrapper.find('[role="alert"]').exists()).toBe(true);
        expect(wrapper.text()).toContain('Attention');
        expect(wrapper.text()).toContain('Texte important');
    });
});
