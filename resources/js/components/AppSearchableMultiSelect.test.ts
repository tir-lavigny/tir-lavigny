import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { afterEach, beforeAll, describe, expect, it } from 'vitest';
import AppSearchableMultiSelect from './AppSearchableMultiSelect.vue';

const options = [
    { value: '1', label: 'Alice Zurcher', detail: 'alice@example.test' },
    { value: '2', label: 'Élodie Rochat', detail: null },
    { value: '3', label: 'Bob Martin' },
];

describe('AppSearchableMultiSelect.vue', () => {
    let wrapper: VueWrapper<any>;

    const mountSelect = (modelValue: string[]): void => {
        wrapper = mount(AppSearchableMultiSelect, {
            attachTo: document.body,
            props: {
                id: 'customers',
                options,
                modelValue,
                placeholder: 'Sélectionner des clients',
                emptyMessage: 'Aucun client trouvé.',
                'onUpdate:modelValue': (value: string[] | undefined) => wrapper.setProps({ modelValue: value }),
            },
        });
    };

    const openList = async (): Promise<void> => {
        await wrapper.find('#customers').trigger('click');
        await flushPromises();
    };

    const items = (): HTMLElement[] => [...document.querySelectorAll<HTMLElement>('[role="option"]')];

    const pick = async (label: string): Promise<void> => {
        items()
            .find((item) => item.textContent!.includes(label))!
            .click();
        await flushPromises();
    };

    beforeAll(() => {
        globalThis.ResizeObserver ??= class {
            observe() {}
            unobserve() {}
            disconnect() {}
        };
        Element.prototype.scrollIntoView ??= () => {};
    });

    afterEach(() => wrapper.unmount());

    it('keeps the list open while several options are picked, and drops one picked again', async () => {
        mountSelect([]);
        expect(wrapper.find('#customers').text()).toBe('Sélectionner des clients');
        await openList();

        await pick('Alice');
        await pick('Bob');
        expect(wrapper.props('modelValue')).toEqual(['1', '3']);
        expect(wrapper.find('#customers').text()).toBe('2 sélectionnés');

        await pick('Alice');
        expect(wrapper.props('modelValue')).toEqual(['3']);
        expect(wrapper.find('#customers').text()).toBe('Bob Martin');
    });

    it('finds an option whatever the accents', async () => {
        mountSelect([]);
        await openList();
        const input = document.querySelector<HTMLInputElement>('[data-slot="popover-content"] input')!;
        input.value = 'elodie';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        await flushPromises();

        expect(items().map((item) => item.textContent!.trim())).toEqual(['Élodie Rochat']);
    });

    it('removes one of the selected options from its badge', async () => {
        mountSelect(['1', '2']);

        await wrapper.find('[aria-label="Retirer Alice Zurcher"]').trigger('click');

        expect(wrapper.props('modelValue')).toEqual(['2']);
    });
});
