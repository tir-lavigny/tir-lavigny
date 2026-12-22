<?php

namespace App\Http\Resources\BackOffice\Invoicing;

use App\Domains\Invoicing\Models\Invoice;
use App\Http\Resources\BackOffice\PageResource;
use Illuminate\Http\Request;

/**
 * @property-read Invoice $resource
 */
class InvoiceResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $invoice = $this->resource;

        return [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'type' => $invoice->type,
            'subject' => $invoice->subject,
            'status' => $invoice->status,
            'billing_customer_id' => $invoice->billing_customer_id,
            'recipient_name' => $invoice->recipient_name,
            'recipient_address' => $invoice->recipient_address,
            'recipient_postal_code' => $invoice->recipient_postal_code,
            'recipient_city' => $invoice->recipient_city,
            'recipient_country' => $invoice->recipient_country,
            'recipient_email' => $invoice->recipient_email,
            'delivery_method' => $invoice->delivery_method,
            'issue_date' => $invoice->issue_date?->toDateString(),
            'due_date' => $invoice->due_date?->toDateString(),
            'subtotal' => $invoice->subtotal,
            'total' => $invoice->total,
            'cancelled_at' => $invoice->cancelled_at,
            'cancellation_reason' => $invoice->cancellation_reason,
            'paid_cents' => $this->whenHas('paid_cents'),
            'credited_cents' => $this->whenHas('credited_cents'),
            'remaining_cents' => $this->whenHas('remaining_cents'),
            'days_overdue' => $this->whenHas('days_overdue'),
            'items' => InvoiceItemResource::collection($this->whenLoaded('items')),
            'document' => FinancialDocumentResource::make($this->whenLoaded('document')),
            'deliveries' => InvoiceDeliveryResource::collection($this->whenLoaded('deliveries')),
            'latest_delivery' => InvoiceDeliveryResource::make($this->whenLoaded('latestDelivery')),
            'reminders' => InvoiceReminderResource::collection($this->whenLoaded('reminders')),
            'latest_reminder' => InvoiceReminderResource::make($this->whenLoaded('latestReminder')),
            'payment_allocations' => PaymentAllocationResource::collection($this->whenLoaded('paymentAllocations')),
            'credit_note_applications' => CreditNoteApplicationResource::collection($this->whenLoaded('creditNoteApplications')),
            'activity_logs' => InvoiceActivityLogResource::collection($this->whenLoaded('activityLogs')),
        ];
    }
}
