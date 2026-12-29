<?php

namespace App\Http\Controllers\BackOffice;

use App\Actions\Member\ArchiveMemberAction;
use App\Actions\Member\DeleteMemberAction;
use App\Actions\Member\DeleteUnusedMemberVouchersAction;
use App\Actions\Member\OnboardMemberAction;
use App\Actions\Member\RestoreMemberAction;
use App\Actions\Member\RetryDavDeleteAction;
use App\Actions\Member\SyncMemberAction;
use App\Actions\Member\UpdateMemberAction;
use App\Domains\Register\Models\Season;
use App\Http\Controllers\Controller;
use App\Http\Requests\BackOffice\ArchiveMemberRequest;
use App\Http\Requests\BackOffice\ForceDeleteMemberRequest;
use App\Http\Requests\BackOffice\StoreMemberRequest;
use App\Http\Requests\BackOffice\UpdateMemberRequest;
use App\MemberStatus;
use App\Models\Member;
use App\Services\MemberDavSyncFailureNotifier;
use App\Traits\SearchesAccentInsensitively;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class MemberController extends Controller implements HasMiddleware
{
    use SearchesAccentInsensitively;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:manage members'),
        ];
    }

    public function index(Request $request): Response
    {
        $search = $request->input('search');
        $status = $request->input('status');
        $archived = $request->boolean('archived');

        $query = Member::query()->withTrashed()->orderByName();

        if ($archived) {
            $query->onlyTrashed();
        } else {
            $query->withoutTrashed();
        }

        if ($status !== null && $status !== '' && in_array($status, MemberStatus::values(), true)) {
            $query->where('status', $status);
        }

        $this->whereAccentInsensitiveLike($query, ['first_name', 'last_name', 'email'], $search);

        $members = $query->paginate(15)->withQueryString();

        return Inertia::render('backOffice/Members/Index', [
            'members' => $members,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'archived' => $archived,
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('backOffice/Members/Create', [
            'statuses' => MemberStatus::labels(),
        ]);
    }

    public function store(
        StoreMemberRequest $request,
        OnboardMemberAction $action,
        MemberDavSyncFailureNotifier $notifier,
    ): RedirectResponse {
        $result = $action->execute($request->validated());
        $redirect = redirect()->route('bo.members.show', $result['member']);

        if ($result['missing_products'] !== []) {
            $redirect->with('warning', 'Membre créé, mais les bons de base n\'ont pas pu être créés : '.implode(', ', $result['missing_products']).'.');
        }

        if (! $result['success']) {
            $notifier->notify($result['member']);

            return $redirect->with('error', 'Membre créé, mais la synchronisation avec les contacts a échoué.');
        }

        $message = $result['vouchers_created'] > 0
            ? 'Membre créé avec succès. '.$result['vouchers_created'].' bon(s) de base créé(s).'
            : 'Membre créé avec succès.';

        return $redirect->with('success', $message);
    }

    public function show(Member $member): Response
    {
        if ($this->canViewSensitiveData()) {
            $member->makeVisible(['avs']);
        }

        $member->load([
            'registration',
            'tickets' => fn ($query) => $query->withTrashed(),
            'vouchers.ticketItems',
            'vouchers.product',
        ]);

        $seasons = Season::orderBy('id', 'desc')->get();
        $vouchers = $member->vouchers;
        $usedVouchers = $vouchers->filter(fn ($voucher) => $voucher->ticketItems->isNotEmpty())->values();
        $unusedVouchers = $vouchers->reject(fn ($voucher) => $voucher->ticketItems->isNotEmpty())->values();

        return Inertia::render('backOffice/Members/Show', [
            'member' => $member,
            'seasons' => $seasons,
            'vouchers' => $vouchers,
            'usedVouchers' => $usedVouchers,
            'unusedVouchers' => $unusedVouchers,
            'registrationSnapshot' => $this->canViewSensitiveData() ? $member->registration?->form_data : null,
            'canDeleteVouchers' => Auth::user()?->can('manage vouchers') ?? false,
        ]);
    }

    public function edit(Member $member): Response
    {
        if ($member->isAnonymized()) {
            abort(403, 'Ce membre a été anonymisé et ne peut plus être modifié.');
        }

        if ($this->canViewSensitiveData()) {
            $member->makeVisible(['avs']);
        }

        return Inertia::render('backOffice/Members/Edit', [
            'member' => $member,
            'statuses' => MemberStatus::labels(),
        ]);
    }

    public function update(
        UpdateMemberRequest $request,
        Member $member,
        UpdateMemberAction $action,
        MemberDavSyncFailureNotifier $notifier,
    ): RedirectResponse {
        if ($member->isAnonymized()) {
            return back()->with('error', 'Ce membre a été anonymisé et ne peut plus être modifié.');
        }

        $result = $action->execute($member, $this->filterSensitiveFields($request->validated()));

        if (! $result['success']) {
            $notifier->notify($result['member']);

            return redirect()->route('bo.members.show', $result['member'])
                ->with('error', 'Membre mis à jour, mais la synchronisation avec les contacts a échoué.');
        }

        return redirect()->route('bo.members.show', $result['member'])
            ->with('success', 'Membre mis à jour avec succès.');
    }

    public function destroy(
        ArchiveMemberRequest $request,
        Member $member,
        ArchiveMemberAction $action,
        MemberDavSyncFailureNotifier $notifier,
    ): RedirectResponse {
        if ($member->isAnonymized()) {
            return back()->with('error', 'Ce membre a été anonymisé et ne peut plus être archivé.');
        }

        $result = $action->execute($member, $request->boolean('delete_vouchers'));

        if (! $result['success']) {
            $notifier->notify($member);

            return redirect()->route('bo.members.index')
                ->with('error', 'Membre archivé, mais la synchronisation avec les contacts a échoué.');
        }

        return redirect()->route('bo.members.index')
            ->with('success', 'Membre archivé avec succès.');
    }

    public function restore(
        Member $member,
        RestoreMemberAction $action,
        MemberDavSyncFailureNotifier $notifier,
    ): RedirectResponse {
        if ($member->isAnonymized()) {
            return back()->with('error', 'Ce membre a été anonymisé et ne peut pas être restauré.');
        }

        $result = $action->execute($member);

        if (! $result['success']) {
            $notifier->notify($result['member']);

            return redirect()->route('bo.members.show', $result['member'])
                ->with('error', 'Membre restauré, mais la synchronisation avec les contacts a échoué.');
        }

        return redirect()->route('bo.members.show', $result['member'])
            ->with('success', 'Membre restauré avec succès.');
    }

    public function forceDelete(
        ForceDeleteMemberRequest $request,
        Member $member,
        DeleteMemberAction $action,
        MemberDavSyncFailureNotifier $notifier,
    ): RedirectResponse {
        if ($member->isAnonymized()) {
            return back()->with('error', 'Ce membre a déjà été anonymisé.');
        }

        $result = $action->execute($member, $request->user());

        if (! $result['dav_success']) {
            $notifier->notify($member, error: $result['dav_error']);

            return redirect()->route('bo.members.index')
                ->with('error', $result['anonymized']
                    ? 'Membre anonymisé, mais la suppression du contact a échoué.'
                    : 'Membre supprimé, mais la suppression du contact a échoué.');
        }

        return redirect()->route('bo.members.index')
            ->with('success', $result['anonymized']
                ? 'Membre anonymisé avec succès. Les données personnelles ont été supprimées.'
                : 'Membre supprimé définitivement.');
    }

    public function destroyUnusedVouchers(
        Member $member,
        DeleteUnusedMemberVouchersAction $action,
    ): RedirectResponse {
        if (! Auth::user()?->can('manage vouchers')) {
            abort(403);
        }

        if ($member->isAnonymized()) {
            return back()->with('error', 'Impossible de supprimer les bons d\'un membre anonymisé.');
        }

        $count = $action->execute($member);

        return back()->with('success', $count.' bon(s) inutilisé(s) supprimé(s).');
    }

    public function retryDavDelete(
        Member $member,
        RetryDavDeleteAction $action,
        MemberDavSyncFailureNotifier $notifier,
    ): RedirectResponse {
        $result = $action->execute($member);

        if (! $result['success']) {
            $notifier->notify($member, error: $result['error']);

            return redirect()->route('bo.members.show', $member)
                ->with('error', 'La suppression du contact DAV a échoué.');
        }

        return redirect()->route('bo.members.show', $member)
            ->with('success', 'Contact DAV supprimé avec succès.');
    }

    public function sync(
        Member $member,
        SyncMemberAction $action,
        MemberDavSyncFailureNotifier $notifier,
    ): RedirectResponse {
        if ($member->isAnonymized()) {
            return back()->with('error', 'Ce membre a été anonymisé et ne peut plus être synchronisé.');
        }

        $result = $action->execute($member);

        if (! $result['success']) {
            $notifier->notify($member);

            return redirect()->route('bo.members.show', $member)
                ->with('error', 'La synchronisation avec les contacts a échoué.');
        }

        return redirect()->route('bo.members.show', $member)
            ->with('success', 'Membre synchronisé avec succès.');
    }

    private function canViewSensitiveData(): bool
    {
        return Auth::user()?->can('view member sensitive data') ?? false;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function filterSensitiveFields(array $data): array
    {
        if ($this->canViewSensitiveData()) {
            return $data;
        }

        unset($data['avs'], $data['is_swiss_citizen']);

        return $data;
    }
}
