<?php

namespace App\Domains\MembershipFees\Actions;

use App\Domains\Invoicing\Actions\Invoices\CreateInvoice;
use App\Domains\Invoicing\Data\InvoiceData;
use App\Domains\Invoicing\Data\InvoiceLineData;
use App\Domains\MembershipFees\Enums\CampaignMemberStatus;
use App\Domains\Invoicing\Enums\InvoiceItemType;
use App\Domains\Invoicing\Enums\InvoiceType;
use App\Domains\MembershipFees\Enums\MembershipFeeCampaignStatus;
use App\Domains\MembershipFees\Exceptions\MembershipFeeException;
use App\Domains\MembershipFees\Models\MembershipFeeCampaign;
use App\Domains\MembershipFees\Models\MembershipFeeCampaignMember;
use App\Domains\MembershipFees\Services\MembershipFeeCampaignActivityLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class GenerateFeeInvoices
{
    public function __construct(
        private readonly CreateInvoice $createInvoice,
        private readonly MembershipFeeCampaignActivityLogger $activityLogger,
    ) {}

    /**
     * @return array{campaign: MembershipFeeCampaign, generated: int}
     */
    public function execute(MembershipFeeCampaign $campaign, User $actor): array
    {
        return DB::transaction(function () use ($campaign, $actor): array {
            $locked = MembershipFeeCampaign::query()->lockForUpdate()->findOrFail($campaign->id);

            if ($locked->status !== MembershipFeeCampaignStatus::Validated) {
                throw MembershipFeeException::campaignNotValidated();
            }

            if ($locked->hasPendingMembers()) {
                throw MembershipFeeException::campaignHasPendingMembers();
            }

            $members = $locked->includedMembers()
                ->with('billingCustomer')
                ->lockForUpdate()
                ->get();

            if ($members->isEmpty()) {
                throw MembershipFeeException::campaignHasNoIncludedMembers();
            }

            $generated = 0;

            foreach ($members as $campaignMember) {
                if ($campaignMember->invoice_id !== null) {
                    continue;
                }

                if ($campaignMember->status !== CampaignMemberStatus::Validated) {
                    throw MembershipFeeException::campaignHasPendingMembers();
                }

                $invoice = $this->createInvoice->execute(new InvoiceData(
                    billingCustomerId: $campaignMember->billing_customer_id,
                    deliveryMethod: $campaignMember->delivery_method,
                    dueDate: $locked->due_date->toImmutable(),
                    lines: $this->lines($locked, $campaignMember),
                    issueDate: $locked->issue_date->toImmutable(),
                    type: InvoiceType::MembershipFee,
                ), $actor, $locked);

                $campaignMember->update(['invoice_id' => $invoice->id]);
                $generated++;
            }

            if (! $locked->hasUninvoicedMembers()) {
                $locked->update([
                    'status' => $locked->hasDraftInvoices()
                        ? MembershipFeeCampaignStatus::Invoiced
                        : MembershipFeeCampaignStatus::Issued,
                ]);
            }

            $this->activityLogger->record($locked, 'campaign.invoices_generated', $actor, metadata: [
                'generated' => $generated,
            ]);

            return [
                'campaign' => $locked->refresh(),
                'generated' => $generated,
            ];
        });
    }

    /**
     * @return array<int, InvoiceLineData>
     */
    private function lines(MembershipFeeCampaign $campaign, MembershipFeeCampaignMember $campaignMember): array
    {
        $feeTypeName = $campaignMember->fee_type_name ?: 'Cotisation';
        $lines = [
            new InvoiceLineData(
                type: InvoiceItemType::Fee,
                description: "Cotisation {$campaign->year} - {$feeTypeName}",
                quantity: '1',
                unitPriceCents: $campaignMember->base_amount_cents,
                metadata: [
                    'membership_fee_campaign_member_id' => $campaignMember->id,
                    'membership_fee_type_id' => $campaignMember->membership_fee_type_id,
                ],
            ),
        ];

        if ($campaignMember->discount_amount_cents > 0) {
            $label = $campaignMember->hasFullExemption() ? 'Exonération totale' : 'Remise individuelle';

            $lines[] = new InvoiceLineData(
                type: InvoiceItemType::Discount,
                description: filled($campaignMember->discount_reason)
                    ? "{$label} - {$campaignMember->discount_reason}"
                    : $label,
                quantity: '1',
                unitPriceCents: -$campaignMember->discount_amount_cents,
                metadata: [
                    'membership_fee_campaign_member_id' => $campaignMember->id,
                    'discount_reason' => $campaignMember->discount_reason,
                    'full_exemption' => $campaignMember->hasFullExemption(),
                ],
            );
        }

        return $lines;
    }
}
