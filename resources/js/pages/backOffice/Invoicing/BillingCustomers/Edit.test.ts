import type { BillingCustomer } from '@/types';
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import Edit from './Edit.vue';

vi.mock('@inertiajs/vue3', async () => ({
    ...(await vi.importActual<object>('@inertiajs/vue3')),
    Head: { render: () => null },
}));

const member = { id: 7, name: 'Alice Martin', email: null };

const mountPage = (customer: object) =>
    mount(Edit, {
        props: {
            billingCustomer: {
                id: 1,
                member_id: 7,
                member,
                name: 'Alice Martin',
                type: 'individual',
                first_name: 'Alice',
                last_name: 'Martin',
                sync_with_member: true,
                closed_at: null,
                ...customer,
            } as unknown as BillingCustomer,
            types: [],
            deliveryMethods: [],
            auditLogs: [],
        },
        global: { stubs: { AppLayout: { template: '<div><slot /></div>' } } },
    });

const syncButton = (wrapper: ReturnType<typeof mountPage>) =>
    wrapper.findAll('button').find((button) => button.text() === 'Synchroniser avec le membre');

describe('BillingCustomers/Edit.vue', () => {
    it('offers to sync a customer with their member', () => {
        const wrapper = mountPage({});

        expect(wrapper.find('#sync_with_member').exists()).toBe(true);
        expect(syncButton(wrapper)).toBeDefined();
    });

    it('does not offer to sync a closed customer', () => {
        const wrapper = mountPage({ closed_at: '2027-01-15T12:00:00Z', sync_with_member: false });

        expect(wrapper.find('#sync_with_member').exists()).toBe(false);
        expect(syncButton(wrapper)).toBeUndefined();
    });

    it('lets the sync of an archived member only be turned off', () => {
        const wrapper = mountPage({ member: null });

        expect(wrapper.find('#sync_with_member').exists()).toBe(true);
        expect(syncButton(wrapper)).toBeUndefined();
    });
});
