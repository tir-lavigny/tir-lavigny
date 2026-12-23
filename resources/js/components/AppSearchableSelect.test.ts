import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { afterEach, beforeAll, describe, expect, it } from 'vitest';
import AppSearchableSelect from './AppSearchableSelect.vue';

const options = [
    { value: '1', label: 'Alice Zurcher', detail: 'alice@example.test' },
    { value: '2', label: 'Élodie Rochat', detail: null },
    { value: '3', label: 'Bob Martin' },
];

describe('AppSearchableSelect.vue', () => {
    let wrapper: VueWrapper<any>;

    const open = async (modelValue = ''): Promise<void> => {
        wrapper = mount(AppSearchableSelect, {
            attachTo: document.body,
            props: {
                id: 'customer',
                options,
                modelValue,
                placeholder: 'Sélectionner un client',
                emptyMessage: 'Aucun client trouvé.',
            },
        });
        await wrapper.find('#customer').trigger('click');
        await flushPromises();
    };

    const search = async (text: string): Promise<void> => {
        const input = document.querySelector<HTMLInputElement>('[data-slot="popover-content"] input')!;
        input.value = text;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        await flushPromises();
    };

    const items = (): HTMLElement[] => [...document.querySelectorAll<HTMLElement>('[role="option"]')];
    const labels = (): string[] => items().map((item) => item.textContent!.replace(/\s+/g, ' ').trim());

    beforeAll(() => {
        globalThis.ResizeObserver ??= class {
            observe() {}
            unobserve() {}
            disconnect() {}
        };
        Element.prototype.scrollIntoView ??= () => {};
    });

    afterEach(() => wrapper.unmount());

    it('shows the placeholder, then the selected option', async () => {
        await open();
        expect(wrapper.find('#customer').text()).toBe('Sélectionner un client');

        await wrapper.setProps({ modelValue: '3' });

        expect(wrapper.find('#customer').text()).toBe('Bob Martin');
    });

    it('lists every option in the given order', async () => {
        await open();

        expect(labels()).toEqual(['Alice Zurcher · alice@example.test', 'Élodie Rochat', 'Bob Martin']);
    });

    it.each([
        ['elodie', 'Élodie Rochat'],
        ['martin bob', 'Bob Martin'],
        ['alice@example', 'Alice Zurcher · alice@example.test'],
    ])('finds the option when "%s" is typed', async (text, expected) => {
        await open();

        await search(text);

        expect(labels()).toEqual([expected]);
    });

    it('says when nothing matches', async () => {
        await open();

        await search('charlie');

        expect(items()).toHaveLength(0);
        expect(document.body.textContent).toContain('Aucun client trouvé.');
    });

    it('selects an option and closes', async () => {
        await open();
        await search('bob');

        items()[0].click();
        await flushPromises();

        expect(wrapper.emitted('update:modelValue')).toEqual([['3']]);
        expect(wrapper.find('#customer').attributes('aria-expanded')).toBe('false');
    });
});
