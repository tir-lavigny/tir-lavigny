import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import InvoiceForm from './InvoiceForm.vue';

const DISCOUNT_HINT = 'Une remise se saisit avec un montant négatif.';

const mountForm = (type: string, unitPrice: string) =>
    mount(InvoiceForm, {
        props: {
            formDefaults: {
                billing_customer_id: '',
                type: 'standard',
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
