import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

import MarkdownContent from './MarkdownContent.vue';

describe('MarkdownContent.vue', () => {
    it('gives level 4 headings an ascii anchor id', async () => {
        const wrapper = mount(MarkdownContent, {
            props: { content: '#### Détente\n\nTexte' },
        });

        await flushPromises();

        expect(wrapper.find('h4').attributes('id')).toBe('detente');
    });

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

    it('sanitizes unsafe links, raw html and component props', async () => {
        const content = [
            '[lien](javascript:alert(1))',
            '<a href="javascript:alert(1)">lien brut</a>',
            '<img src="x" onerror="alert(1)">',
            '<script>window.__xss = true</script>',
            '<iframe srcdoc="<script>alert(1)</script>"></iframe>',
            '::button{href="javascript:alert(1)"}',
            'Bouton',
            '::',
        ].join('\n\n');

        const wrapper = mount(MarkdownContent, {
            props: { content },
        });

        await flushPromises();

        expect(wrapper.find('[href*="javascript"]').exists()).toBe(false);
        expect(wrapper.find('[onerror]').exists()).toBe(false);
        expect(wrapper.find('[srcdoc]').exists()).toBe(false);
        expect(wrapper.find('script').exists()).toBe(false);
        expect(wrapper.find('iframe').exists()).toBe(false);
        expect(wrapper.find('a[href]').exists()).toBe(false);
    });
});
