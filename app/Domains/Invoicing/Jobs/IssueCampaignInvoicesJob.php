<?php

namespace App\Domains\Invoicing\Jobs;

use App\Domains\Invoicing\Actions\MembershipFees\IssueCampaignInvoices;
use App\Domains\Invoicing\Models\MembershipFeeCampaign;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Issues the drafts of a campaign in short slices: the scheduled worker stops a job after 60 seconds, so
 * each slice queues the next one until every draft has been handled.
 */
class IssueCampaignInvoicesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const SLICE_SECONDS = 30;

    public int $tries = 3;

    public int $backoff = 60;

    /**
     * @param  string  $startedAt  identifies the run, so that a job left over from an abandoned one stops
     * @param  array<int, string>  $errors
     */
    public function __construct(
        public int $campaignId,
        public int $actorId,
        public string $startedAt,
        public int $afterInvoiceId = 0,
        public array $errors = [],
    ) {}

    public function handle(IssueCampaignInvoices $issue): void
    {
        $campaign = $this->currentCampaign();

        if ($campaign === null) {
            return;
        }

        $actor = User::query()->findOrFail($this->actorId);
        $result = $issue->execute($campaign, $actor, $this->afterInvoiceId, now()->addSeconds(self::SLICE_SECONDS));
        $errors = [...$this->errors, ...$result['errors']];

        if ($result['next_after_id'] !== null) {
            self::dispatch($this->campaignId, $this->actorId, $this->startedAt, $result['next_after_id'], $errors);

            return;
        }

        $issue->finish($campaign, $actor, $errors);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Campaign invoice issuance interrupted', [
            'campaign_id' => $this->campaignId,
            'user_id' => $this->actorId,
            'exception' => $exception,
        ]);

        $campaign = $this->currentCampaign();

        if ($campaign !== null) {
            app(IssueCampaignInvoices::class)->finish($campaign, User::query()->find($this->actorId), [
                ...$this->errors,
                'L’émission a été interrompue. Relancez-la pour les factures restantes.',
            ]);
        }
    }

    private function currentCampaign(): ?MembershipFeeCampaign
    {
        return MembershipFeeCampaign::query()
            ->where('issuing_started_at', $this->startedAt)
            ->find($this->campaignId);
    }
}
