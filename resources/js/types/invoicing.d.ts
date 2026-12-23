import type { PaginatedData } from './index';

/**
 * What the invoicing pages receive: one interface per class of app/Http/Resources/BackOffice. The
 * optional fields are only sent to the pages that use them.
 */

export interface UserReference {
    id: number;
    name: string;
}

export interface MemberReference {
    id: number;
    name: string;
    email: string | null;
}

export interface AuditLogEntry {
    id: number;
    action_label: string;
    user_name: string | null;
    created_at: string; // ISO 8601 format
    changes: Array<{ label: string; old: string; new: string }>;
}

export interface BillingCustomer {
    id: number;
    name: string;
    type: 'individual' | 'organization';
    first_name: string | null;
    last_name: string | null;
    organization_name: string | null;
    address: string;
    postal_code: string;
    city: string;
    country: string;
    email: string | null;
    phone: string | null;
    preferred_invoice_delivery: 'email' | 'postal';
    member_id: number | null;
    sync_with_member: boolean;
    last_synced_at: string | null;
    closed_at: string | null;
    member?: MemberReference | null;
}

export interface BillingCustomerReference {
    id: number;
    name: string;
}

export interface FinancialDocument {
    id: number;
    status: 'pending' | 'stored' | 'failed';
    error: string | null;
    can_retry: boolean;
}

export interface InvoiceReference {
    id: number;
    invoice_number: string | null;
    status: Invoice['status'];
    recipient_name: string;
    total: string;
}

export interface InvoiceItem {
    id: number;
    type: 'product' | 'fee' | 'discount' | 'adjustment';
    type_label: string;
    description: string;
    quantity: string;
    unit_price: string;
    total: string;
    product_id: number | null;
    metadata: Record<string, unknown> | null;
}

export interface InvoiceDelivery {
    id: number;
    channel: 'email' | 'postal';
    recipient: string;
    status: 'pending' | 'sent' | 'failed' | 'printed';
    error: string | null;
    processed_at: string | null;
    created_at: string;
    processor?: UserReference | null;
}

export interface InvoiceReminder {
    id: number;
    channel: 'email' | 'postal';
    recipient: string;
    outstanding_amount: string;
    status: 'pending' | 'sent' | 'failed' | 'printed';
    error: string | null;
    processed_at: string | null;
    created_at: string;
    processor?: UserReference | null;
}

export interface InvoiceActivityLog {
    id: number;
    action: string;
    action_label: string;
    created_at: string;
    user?: UserReference | null;
}

export interface Invoice {
    id: number;
    invoice_number: string | null;
    type: 'membership_fee' | 'one_off';
    subject: string | null;
    status: 'draft' | 'issued' | 'partially_paid' | 'paid' | 'cancelled';
    billing_customer_id: number;
    recipient_name: string;
    recipient_address: string;
    recipient_postal_code: string;
    recipient_city: string;
    recipient_country: string;
    recipient_email: string | null;
    delivery_method: 'email' | 'postal';
    issue_date: string | null; // YYYY-MM-DD
    due_date: string | null; // YYYY-MM-DD
    subtotal: string;
    total: string;
    cancelled_at: string | null;
    cancellation_reason: string | null;
    paid_cents?: number;
    credited_cents?: number;
    remaining_cents?: number;
    days_overdue?: number;
    items?: InvoiceItem[];
    document?: FinancialDocument | null;
    deliveries?: InvoiceDelivery[];
    latest_delivery?: InvoiceDelivery | null;
    reminders?: InvoiceReminder[];
    latest_reminder?: InvoiceReminder | null;
    payment_allocations?: PaymentAllocation[];
    credit_note_applications?: CreditNoteApplication[];
    activity_logs?: InvoiceActivityLog[];
}

export interface PaymentAllocation {
    id: number;
    amount: string;
    created_at: string;
    reversed_at: string | null;
    reversal_reason: string | null;
    reverser?: UserReference | null;
    invoice?: InvoiceReference;
    payment?: Payment;
}

export interface Payment {
    id: number;
    billing_customer_id: number | null;
    amount: string;
    method: 'bank_transfer' | 'cash' | 'card' | 'other';
    method_label: string;
    payment_date: string; // YYYY-MM-DD
    reference: string | null;
    notes: string | null;
    voided_at: string | null;
    void_reason: string | null;
    allocated_cents?: number;
    unallocated_cents?: number;
    billing_customer?: BillingCustomerReference | null;
    creator?: UserReference | null;
    voider?: UserReference | null;
    allocations?: PaymentAllocation[];
}

export interface CreditNoteItem {
    id: number;
    invoice_item_id: number | null;
    description: string;
    quantity: string;
    unit_price: string;
    total: string;
}

export interface CreditNoteApplicationReversal {
    id: number;
    amount: string;
    reason: string;
    reversed_at: string;
}

export interface CreditNoteApplication {
    id: number;
    credit_note_id: number;
    invoice_id: number;
    amount: string;
    applied_at: string;
    credit_note_number?: string | null;
    invoice?: InvoiceReference;
    reversals?: CreditNoteApplicationReversal[];
}

export interface CreditNoteRefund {
    id: number;
    amount: string;
    refund_date: string; // YYYY-MM-DD
    payment_method_label: string;
    reversed_at: string | null;
    reversal_reason: string | null;
    reverser?: UserReference | null;
}

export interface CreditNoteReversal {
    id: number;
    credit_note_reversal_number: string | null;
    status: 'draft' | 'issued';
    reason: string;
    total: string;
    document?: FinancialDocument | null;
}

export interface CreditNote {
    id: number;
    invoice_id: number;
    credit_note_number: string | null;
    status: 'draft' | 'issued' | 'partially_used' | 'fully_used' | 'partially_reversed' | 'reversed';
    reason: string;
    issue_date: string | null; // YYYY-MM-DD
    issued_at: string | null;
    total: string;
    recipient_name: string;
    recipient_address: string;
    recipient_postal_code: string;
    recipient_city: string;
    recipient_country: string;
    invoice?: InvoiceReference;
    items?: CreditNoteItem[];
    applications?: CreditNoteApplication[];
    refunds?: CreditNoteRefund[];
    reversals?: CreditNoteReversal[];
    document?: FinancialDocument | null;
}

export interface InvoicingSettings {
    creditor_name: string;
    creditor_address: string | null;
    creditor_postal_code: string;
    creditor_city: string;
    creditor_country: string;
    creditor_iban: string;
    reply_to_email: string | null;
    envelope_window: 'left' | 'right';
}

export interface MembershipFeeType {
    id: number;
    name: string;
    member_status: 'active' | 'passive' | null;
    is_active: boolean;
    description: string | null;
    amount: string;
}

export interface MembershipFeeCampaign {
    id: number;
    year: number;
    name: string;
    issue_date: string; // YYYY-MM-DD
    due_date: string; // YYYY-MM-DD
    status: 'draft' | 'preview' | 'validated' | 'invoiced' | 'issued' | 'cancelled';
    members_count?: number;
    draft_invoices_count?: number;
    non_draft_invoices_count?: number;
}

export interface MembershipFeeCampaignMember {
    id: number;
    member_id: number;
    invoice_id: number | null;
    fee_type_name: string | null;
    base_amount: string;
    discount_amount: string;
    discount_reason: string | null;
    final_amount: string;
    is_full_exemption: boolean;
    status: 'pending' | 'validated' | 'excluded';
    delivery_method: 'email' | 'postal';
    member?: MemberReference | null;
    invoice?: InvoiceReference | null;
    validator?: UserReference | null;
}

export interface MembershipFeeCampaignActivityLog {
    id: number;
    action: string;
    action_label: string;
    metadata: Record<string, unknown> | null;
    created_at: string;
    user?: UserReference | null;
    member?: MemberReference | null;
}

export type PaginatedBillingCustomers = PaginatedData<BillingCustomer>;
export type PaginatedInvoices = PaginatedData<Invoice>;
export type PaginatedPayments = PaginatedData<Payment>;
export type PaginatedCreditNotes = PaginatedData<CreditNote>;
export type PaginatedMembershipFeeTypes = PaginatedData<MembershipFeeType>;
export type PaginatedMembershipFeeCampaigns = PaginatedData<MembershipFeeCampaign>;
export type PaginatedMembershipFeeCampaignMembers = PaginatedData<MembershipFeeCampaignMember>;
