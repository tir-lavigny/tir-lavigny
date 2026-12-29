<?php

namespace App\Actions\Member;

use App\Domains\Register\Models\Voucher;
use App\Models\ActivityLog;
use App\Models\Member;
use App\Models\MemberRegistration;
use App\Models\User;
use App\Services\MemberDataOwnerInterface;
use App\Services\MemberSyncService;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DeleteMemberAction
{
    /**
     * @param  iterable<MemberDataOwnerInterface>  $dataOwners
     */
    public function __construct(
        private readonly MemberSyncService $sync,
        #[Tag(MemberDataOwnerInterface::class)]
        private readonly iterable $dataOwners,
    ) {}

    /** @return array{anonymized: bool, dav_success: bool, dav_error: string|null} */
    public function execute(Member $member, User $actor): array
    {
        $hasVouchers = $member->vouchers()->withTrashed()->exists();
        $hasTickets = $member->tickets()->withTrashed()->exists();
        $anonymized = $hasVouchers || $hasTickets || $this->isKeptByADataOwner($member);
        $registrationId = $member->registration?->id;

        DB::transaction(function () use ($member, $anonymized, $registrationId, $actor): void {
            if ($registrationId !== null) {
                MemberRegistration::whereKey($registrationId)->delete();
            }

            foreach ($this->dataOwners as $dataOwner) {
                $dataOwner->eraseMemberData($member, $actor);
            }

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

    private function isKeptByADataOwner(Member $member): bool
    {
        foreach ($this->dataOwners as $dataOwner) {
            if ($dataOwner->mustKeepMember($member)) {
                return true;
            }
        }

        return false;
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
