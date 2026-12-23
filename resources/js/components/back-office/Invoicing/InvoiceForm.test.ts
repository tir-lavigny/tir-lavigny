import AppSearchableMultiSelect from '@/components/AppSearchableMultiSelect.vue';
import { router } from '@inertiajs/vue3';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import InvoiceForm from './InvoiceForm.vue';

// The form reacts to its own data, unlike the one of the global mock.
vi.mock('@inertiajs/vue3', async (importOriginal) => await importOriginal());

const DISCOUNT_HINT = 'Une remise se saisit avec un montant négatif.';

const mountForm = (type: string, unitPrice: string) =>
    mount(InvoiceForm, {
        props: {
            formDefaults: {
                billing_customer_id: '',
                type: 'standard',
                subject: '',
                delivery_method: 'postal',
                issue_date: '2027-01-15',
                due_date: '2027-02-14',
                items: [{ type, description: 'Ligne', quantity: '1', unit_price: unitPrice, product_id: null, metadata: null }],
            },
            billingCustomers: [],
            deliveryMethods: [],
            itemTypes: [],
            invoiceTypes: [],
            previewUrl: '/preview',
            submitLabel: 'Créer',
            onSubmit: vi.fn(),
        },
        global: { stubs: { Tooltip: true, AppTooltipIconButton: true, Select: true } },
    });

describe('InvoiceForm.vue', () => {
    beforeEach(() => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false } as Response));
    });

    afterEach(() => vi.unstubAllGlobals());

    it('says at once that a discount is a negative amount', () => {
        expect(mountForm('discount', '30.00').text()).toContain(DISCOUNT_HINT);
    });

    it.each([
        ['discount', '-30.00'],
        ['product', '30.00'],
    ])('accepts a %s line of %s', (type, unitPrice) => {
        expect(mountForm(type, unitPrice).text()).not.toContain(DISCOUNT_HINT);
    });

    it('shows no amount when the lines cannot be calculated', async () => {
        const wrapper = mountForm('discount', '30.00');
        await flushPromises();

        expect(wrapper.text()).toContain('Total: –');
        expect(wrapper.text()).toContain('Les totaux s’affichent dès que les lignes sont complètes et valides.');
    });
});

describe('InvoiceForm.vue with several recipients', () => {
    const alice = { id: 1, name: 'Alice Martin', email: 'alice@example.test', preferred_invoice_delivery: 'postal' };
    const bob = { id: 2, name: 'Bob Rochat', email: null, preferred_invoice_delivery: 'email' };
    const zoe = { id: 7, name: 'Zoé Abt', email: 'zoe@example.test' };

    const mountRecipients = (recipients: string[] = []) => {
        const onSubmit = vi.fn();
        const wrapper = mount(InvoiceForm, {
            props: {
                formDefaults: {
                    recipients,
                    type: 'one_off',
                    subject: 'Voyage 2026',
                    delivery_method: 'email',
                    issue_date: '2027-01-15',
                    due_date: '2027-02-14',
                    items: [],
                },
                billingCustomers: [alice, bob],
                members: [zoe],
                deliveryMethods: [
                    { value: 'email', label: 'Email' },
                    { value: 'postal', label: 'Postal' },
                ],
                itemTypes: [],
                invoiceTypes: [],
                previewUrl: '/preview',
                submitLabel: 'Enregistrer le brouillon',
                onSubmit,
            },
            global: { stubs: { Tooltip: true, AppTooltipIconButton: true, Select: true } },
        });
        const select = async (values: string[]): Promise<void> => {
            await wrapper.findComponent(AppSearchableMultiSelect).setValue(values);
        };
        const submitted = async (): Promise<any> => {
            await wrapper.find('form').trigger('submit');
            const post = vi.spyOn(router, 'post').mockImplementation(() => {});
            onSubmit.mock.lastCall![0].post('/invoices');

            return post.mock.lastCall![1];
        };

        return { wrapper, select, submitted };
    };

    beforeEach(() => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false } as Response));
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    it('offers customers and members without billing customer, sorted by name', () => {
        const options = mountRecipients().wrapper.findComponent(AppSearchableMultiSelect).props('options');

        expect(options.map(({ label, detail }) => [label, detail])).toEqual([
            ['Alice Martin', 'alice@example.test'],
            ['Bob Rochat', null],
            ['Zoé Abt', 'zoe@example.test · nouveau client'],
        ]);
    });

    it('invoices a single customer the way they prefer', async () => {
        const { wrapper, select, submitted } = mountRecipients();

        await select(['customer:1']);

        expect(wrapper.find('button[type="submit"]').text()).toBe('Enregistrer le brouillon');
        expect(await submitted()).toMatchObject({ billing_customer_ids: [1], member_ids: [], delivery_method: 'postal' });
    });

    it('invoices several people according to the preference of each one', async () => {
        const { wrapper, select, submitted } = mountRecipients();

        await select(['customer:1', 'customer:2', 'member:7']);

        expect(wrapper.find('button[type="submit"]').text()).toBe('Créer 3 brouillons');
        expect(wrapper.text()).toContain('Sans adresse email, envoi postal : Bob Rochat.');
        expect(await submitted()).toMatchObject({
            billing_customer_ids: [1, 2],
            member_ids: [7],
            delivery_method: null,
            subject: 'Voyage 2026',
        });
    });
});
