<?php

namespace App\Domains\MembershipFees\Actions;

use App\Domains\Invoicing\Actions\Invoices\IssueInvoice;
use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\Invoicing\Exceptions\InvoiceNotIssuable;
use App\Domains\Invoicing\Exceptions\InvoicingSettingsMissing;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\MembershipFees\Enums\MembershipFeeCampaignStatus;
use App\Domains\MembershipFees\Models\MembershipFeeCampaign;
use App\Domains\MembershipFees\Services\MembershipFeeCampaignActivityLogger;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class IssueCampaignInvoices
{
    public function __construct(
        private readonly IssueInvoice $issueInvoice,
        private readonly MembershipFeeCampaignActivityLogger $activityLogger,
    ) {}

    /**
     * Issues the drafts in order until none is left or the deadline has passed. An invoice that cannot be
     * issued stays a draft and is skipped.
     *
     * @return array{next_after_id: int|null, errors: array<int, string>} next_after_id is null once every draft was handled
     */
    public function execute(MembershipFeeCampaign $campaign, User $actor, int $afterId, CarbonInterface $deadline): array
    {
        $errors = [];

        while (($invoice = $this->nextDraft($campaign, $afterId)) !== null) {
            if (now()->greaterThanOrEqualTo($deadline)) {
                return ['next_after_id' => $afterId, 'errors' => $errors];
            }

            $error = $this->issue($campaign, $invoice, $actor);

            if ($error !== null) {
                $errors[] = $error;
            }

            $afterId = $invoice->id;
        }

        return ['next_after_id' => null, 'errors' => $errors];
    }

    /**
     * @param  array<int, string>  $errors
     */
    public function finish(MembershipFeeCampaign $campaign, ?User $actor, array $errors): void
    {
        DB::transaction(function () use ($campaign, $actor, $errors): void {
            $locked = MembershipFeeCampaign::query()->lockForUpdate()->findOrFail($campaign->id);
            $issued = $locked->invoices()->where('issued_at', '>=', $locked->issuing_started_at)->count();

            if (
                ! $locked->hasDraftInvoices()
                && ! $locked->hasUninvoicedMembers()
                && $locked->includedMembers()->exists()
            ) {
                $locked->status = MembershipFeeCampaignStatus::Issued;
            }

            $locked->issuing_started_at = null;
            $locked->save();

            $this->activityLogger->record($locked, 'campaign.invoices_issued', $actor, metadata: [
                'issued' => $issued,
                'errors' => $errors,
            ]);
        });
    }

    private function nextDraft(MembershipFeeCampaign $campaign, int $afterId): ?Invoice
    {
        return $campaign->invoices()
            ->where('status', InvoiceStatus::Draft)
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->first();
    }

    private function issue(MembershipFeeCampaign $campaign, Invoice $invoice, User $actor): ?string
    {
        try {
            $this->issueInvoice->execute($invoice, $actor);

            return null;
        } catch (Throwable $exception) {
            $context = [
                'campaign_id' => $campaign->id,
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'user_id' => $actor->id,
                'exception' => $exception,
            ];

            if ($exception instanceof InvoiceNotIssuable || $exception instanceof InvoicingSettingsMissing) {
                Log::warning('Campaign invoice issuance skipped', $context);
                $reason = $exception->getMessage();
            } else {
                report($exception);
                Log::error('Campaign invoice issuance failed', $context);
                $reason = "La facture #{$invoice->id} n’a pas pu être émise.";
            }

            return "{$invoice->recipient_name} : {$reason}";
        }
    }
}
