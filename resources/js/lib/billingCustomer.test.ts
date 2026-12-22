import { describe, expect, it } from 'vitest';
import { billingCustomerName } from './billingCustomer';

describe('billingCustomerName', () => {
    it('uses the organization name of an organization', () => {
        expect(billingCustomerName({ type: 'organization', first_name: null, last_name: null, organization_name: 'Commune de Lavigny' })).toBe(
            'Commune de Lavigny',
        );
    });

    it('uses the full name of an individual', () => {
        expect(billingCustomerName({ type: 'individual', first_name: 'Alice', last_name: 'Martin', organization_name: null })).toBe('Alice Martin');
    });

    it('shows a dash without a name', () => {
        expect(billingCustomerName({ type: 'individual', first_name: null, last_name: null, organization_name: null })).toBe('—');
    });
});
