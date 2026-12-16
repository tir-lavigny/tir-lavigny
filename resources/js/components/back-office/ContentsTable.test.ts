import type { Content } from '@/types';
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import ContentsTable from './ContentsTable.vue';

const makeContents = (count: number): Content[] =>
    Array.from({ length: count }, (_, index) => ({ id: index + 1, title: `Template ${index + 1}`, body: '', events_count: 0 }) as unknown as Content);

const mountOnSecondPage = async (count: number) => {
    const wrapper = mount(ContentsTable, { props: { contents: makeContents(count), pageSize: 2 } });
    await wrapper
        .findAll('button')
        .find((button) => button.text() === 'Suivant')!
        .trigger('click');

    return wrapper;
};

describe('ContentsTable', () => {
    it('shows refreshed contents without leaving the current page', async () => {
        const wrapper = await mountOnSecondPage(4);
        expect(wrapper.text()).toContain('Template 3');

        await wrapper.setProps({ contents: makeContents(4).map((content) => ({ ...content, title: `Renamed ${content.id}` })) });

        expect(wrapper.text()).toContain('Renamed 3');
        expect(wrapper.text()).not.toContain('Renamed 1');
    });

    it('goes back to the last page when the current one becomes empty', async () => {
        const wrapper = await mountOnSecondPage(3);
        expect(wrapper.text()).toContain('Template 3');

        await wrapper.setProps({ contents: makeContents(2) });

        expect(wrapper.text()).toContain('Template 1');
    });

    it('returns to the first page when filtering', async () => {
        const wrapper = await mountOnSecondPage(4);

        await wrapper.find('input').setValue('Template 1');

        expect(wrapper.text()).toContain('Template 1');
        expect(wrapper.text()).not.toContain('Pas de résultats');
    });
});
