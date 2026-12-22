<?php

namespace App\Domains\Invoicing\Actions\Invoices;

use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\Invoicing\Enums\MembershipFeeCampaignStatus;
use App\Domains\Invoicing\Exceptions\InvoiceNotDraft;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Models\MembershipFeeCampaign;
use App\Domains\Invoicing\Services\InvoiceActivityLogger;
use App\Domains\Invoicing\Services\MembershipFeeCampaignActivityLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeleteDraftInvoice
{
    public function __construct(
        private readonly InvoiceActivityLogger $activityLogger,
        private readonly MembershipFeeCampaignActivityLogger $campaignLogger,
    ) {}

    /**
     * The campaign is locked before the invoice, as in every campaign action, to avoid deadlocks.
     */
    public function execute(Invoice $invoice, User $actor): void
    {
        DB::transaction(function () use ($invoice, $actor): void {
            $campaign = $invoice->membership_fee_campaign_id === null
                ? null
                : MembershipFeeCampaign::query()->lockForUpdate()->find($invoice->membership_fee_campaign_id);
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($locked->status !== InvoiceStatus::Draft) {
                throw InvoiceNotDraft::for($locked);
            }

            // Deleting the invoice clears the invoice_id of its logs: only the metadata still identifies it.
            $this->activityLogger->record($locked, 'invoice.deleted', $actor, metadata: [
                'invoice_id' => $locked->id,
                'billing_customer_id' => $locked->billing_customer_id,
                'membership_fee_campaign_id' => $locked->membership_fee_campaign_id,
                'type' => $locked->type->value,
                'total_cents' => $locked->total_cents,
            ]);
            $locked->delete();

            if ($campaign === null) {
                return;
            }

            if ($campaign->status === MembershipFeeCampaignStatus::Invoiced) {
                $campaign->update(['status' => MembershipFeeCampaignStatus::Validated]);
            }

            $this->campaignLogger->record($campaign, 'campaign.invoice_draft_deleted', $actor, metadata: [
                'invoice_id' => $locked->id,
            ]);
        });
    }
}
