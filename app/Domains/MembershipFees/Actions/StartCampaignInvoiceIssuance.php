<?php

namespace App\Domains\MembershipFees\Actions;

use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\Invoicing\Services\InvoicingSettingsService;
use App\Domains\MembershipFees\Exceptions\MembershipFeeException;
use App\Domains\MembershipFees\Jobs\IssueCampaignInvoicesJob;
use App\Domains\MembershipFees\Models\MembershipFeeCampaign;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class StartCampaignInvoiceIssuance
{
    public function __construct(
        private readonly InvoicingSettingsService $settings,
    ) {}

    /**
     * Queues the issuance and returns the number of invoices to issue.
     */
    public function execute(MembershipFeeCampaign $campaign, User $actor): int
    {
        $this->settings->assertConfigured();

        $startedAt = now()->startOfSecond();

        $draftCount = DB::transaction(function () use ($campaign, $startedAt): int {
            $locked = MembershipFeeCampaign::query()->lockForUpdate()->findOrFail($campaign->id);

            if ($locked->isIssuing()) {
                throw MembershipFeeException::campaignIsIssuing();
            }

            $draftCount = $locked->invoices()->where('status', InvoiceStatus::Draft)->count();

            if ($draftCount === 0) {
                throw MembershipFeeException::campaignHasNoDraftInvoices();
            }

            $locked->update(['issuing_started_at' => $startedAt]);

            return $draftCount;
        });

        IssueCampaignInvoicesJob::dispatch($campaign->id, $actor->id, $startedAt->toDateTimeString());

        return $draftCount;
    }
}
