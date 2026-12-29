import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import PaymentFields from './PaymentFields.vue';

describe('PaymentFields.vue', () => {
    it('keeps the amount as text when it is typed', async () => {
        const wrapper = mount(PaymentFields, { props: { methods: [], errors: {} } });

        await wrapper.find('#amount').setValue('45.5');

        expect(wrapper.emitted('update:amount')).toEqual([['45.5']]);
    });
});
