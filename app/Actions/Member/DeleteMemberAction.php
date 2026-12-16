<?php

namespace App\Actions\Member;

use App\Domains\Invoicing\Models\BillingCustomer;
use App\Models\ActivityLog;
use App\Models\Member;
use App\Models\MemberRegistration;
use App\Models\Voucher;
use App\Services\MemberSyncService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DeleteMemberAction
{
    public function __construct(
        private readonly MemberSyncService $sync,
    ) {}

    /** @return array{anonymized: bool, dav_success: bool, dav_error: string|null} */
    public function execute(Member $member): array
    {
        $hasVouchers = $member->vouchers()->withTrashed()->exists();
        $hasTickets = $member->tickets()->withTrashed()->exists();
        $hasCampaigns = $member->membershipFeeCampaignMembers()->exists();
        $hasInvoices = $member->billingCustomer?->invoices()->exists() ?? false;
        $anonymized = $hasVouchers || $hasTickets || $hasCampaigns || $hasInvoices;
        $registrationId = $member->registration?->id;

        DB::transaction(function () use ($member, $anonymized, $registrationId, $hasInvoices, $hasCampaigns): void {
            if ($registrationId !== null) {
                MemberRegistration::whereKey($registrationId)->delete();
            }

            $this->cleanBillingCustomer($member->billingCustomer, $hasInvoices, $hasCampaigns);

            if ($anonymized) {
                $this->anonymize($member);
            } else {
                $member->forceDelete();
            }

            $this->purgeActivityLogs($member, $registrationId, $anonymized ? 'anonymized' : 'deleted');
        });

        $syncResult = $this->sync->delete($member);

        return [
            'anonymized' => $anonymized,
            'dav_success' => $syncResult['success'],
            'dav_error' => $syncResult['error'],
        ];
    }

    /**
     * Invoices are accounting records: the billing profile they refer to is kept as is. Without any
     * invoice, its personal data is erased, or the whole profile when no campaign refers to it.
     */
    private function cleanBillingCustomer(?BillingCustomer $billingCustomer, bool $hasInvoices, bool $hasCampaigns): void
    {
        if ($billingCustomer === null) {
            return;
        }

        if ($hasInvoices) {
            $billingCustomer->update(['sync_with_member' => false]);

            return;
        }

        if (! $hasCampaigns) {
            $billingCustomer->delete();

            return;
        }

        $billingCustomer->update([
            'first_name' => '[Deleted]',
            'last_name' => '',
            'organization_name' => null,
            'address' => '',
            'postal_code' => '',
            'city' => '',
            'country' => '',
            'email' => null,
            'phone' => null,
            'sync_with_member' => false,
        ]);
        $billingCustomer->purgeAuditLogs();
    }

    private function anonymize(Member $member): void
    {
        $member->forceFill([
            'first_name' => '[Deleted]',
            'last_name' => '',
            'email' => null,
            'tel' => null,
            'avs' => null,
            'avs_hash' => null,
            'is_swiss_citizen' => null,
            'street' => null,
            'npa' => null,
            'city' => null,
            'canton' => null,
            'country' => null,
            'dav_synced_at' => null,
            'dav_synced_snapshot' => null,
            'dav_sync_error' => null,
            'anonymized_at' => now(),
        ])->saveQuietly();

        $member->vouchers()
            ->withTrashed()
            ->whereDoesntHave('ticketItems', fn ($query) => $query->withTrashed())
            ->get()
            ->each(fn (Voucher $voucher) => $voucher->forceDelete());

        $member->delete();
    }

    private function purgeActivityLogs(Member $member, ?int $registrationId, string $action): void
    {
        ActivityLog::where('model', Member::class)
            ->where('model_id', $member->id)
            ->delete();

        if ($registrationId !== null) {
            ActivityLog::where('model', MemberRegistration::class)
                ->where('model_id', $registrationId)
                ->delete();
        }

        ActivityLog::create([
            'model' => Member::class,
            'model_id' => $member->id,
            'action' => $action,
            'changes' => json_encode([]),
            'user_id' => Auth::id(),
        ]);
    }
}
