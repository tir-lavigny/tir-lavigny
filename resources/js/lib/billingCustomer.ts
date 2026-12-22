import type { BillingCustomer } from '@/types';

export const billingCustomerName = (customer: Pick<BillingCustomer, 'type' | 'first_name' | 'last_name' | 'organization_name'>): string => {
    if (customer.type === 'organization') {
        return customer.organization_name || '—';
    }

    return [customer.first_name, customer.last_name].filter(Boolean).join(' ') || '—';
};
