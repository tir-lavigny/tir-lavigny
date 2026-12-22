<?php

namespace Tests\Feature\BackOffice;

use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\MembershipFees\Models\MembershipFeeCampaignMember;
use App\Mail\MemberDavSyncFailed;
use App\Models\Member;
use App\Models\MemberRegistration;
use App\Models\Product;
use App\Models\Season;
use App\Models\Ticket;
use App\Models\TicketItem;
use App\Models\User;
use App\Models\Voucher;
use App\Services\DavServiceInterface;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Tests\TestCase;

class MemberControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);

        $davMock = Mockery::mock(DavServiceInterface::class);
        $davMock->shouldReceive('updateMember')->andReturn(true);
        $davMock->shouldReceive('createContactFromMember')->andReturn(['uid' => 'uid-123']);
        $davMock->shouldReceive('deleteMember')->andReturn(true);
        $this->app->instance(DavServiceInterface::class, $davMock);
    }

    public function test_index_returns_members(): void
    {
        Member::factory()->create(['last_name' => 'Dupont']);

        $response = $this->get(route('bo.members.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('backOffice/Members/Index')
            ->has('members.data', 1)
        );
    }

    public function test_index_renders_members_with_legacy_plaintext_avs(): void
    {
        $member = Member::factory()->create();

        DB::table('members')->where('id', $member->id)->update(['avs' => '756.0000.0000.00']);

        $response = $this->get(route('bo.members.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('backOffice/Members/Index')
            ->has('members.data', 1)
        );
    }

    public function test_index_sorts_members_by_name(): void
    {
        Member::factory()->create(['first_name' => 'Zoe', 'last_name' => 'Bernard']);
        Member::factory()->create(['first_name' => 'Alice', 'last_name' => 'Zurcher']);
        Member::factory()->create(['first_name' => 'Alice', 'last_name' => 'Andre']);

        $response = $this->get(route('bo.members.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('members.data.0.first_name', 'Alice')
            ->where('members.data.0.last_name', 'Andre')
            ->where('members.data.1.first_name', 'Alice')
            ->where('members.data.1.last_name', 'Zurcher')
            ->where('members.data.2.first_name', 'Zoe')
        );
    }

    public function test_index_searches_members_without_accents(): void
    {
        Member::factory()->create(['first_name' => 'Émile', 'last_name' => 'Généreux']);
        Member::factory()->create(['first_name' => 'Zoe', 'last_name' => 'Bernard']);

        $response = $this->get(route('bo.members.index', ['search' => 'emile']));

        $response->assertInertia(fn (Assert $page) => $page
            ->has('members.data', 1)
            ->where('members.data.0.first_name', 'Émile')
            ->where('filters.search', 'emile')
        );
    }

    public function test_index_filters_by_status(): void
    {
        Member::factory()->create(['first_name' => 'Active']);
        Member::factory()->passive()->create(['first_name' => 'Passive']);

        $response = $this->get(route('bo.members.index', ['status' => 'passive']));

        $response->assertInertia(fn (Assert $page) => $page
            ->has('members.data', 1)
            ->where('members.data.0.first_name', 'Passive')
        );
    }

    public function test_index_shows_archived_members(): void
    {
        Member::factory()->create(['first_name' => 'Active']);
        Member::factory()->archived()->create(['first_name' => 'Archived']);

        $response = $this->get(route('bo.members.index', ['archived' => 1]));

        $response->assertInertia(fn (Assert $page) => $page
            ->has('members.data', 1)
            ->where('members.data.0.first_name', 'Archived')
        );
    }

    public function test_create_returns_form(): void
    {
        $response = $this->get(route('bo.members.create'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('backOffice/Members/Create')
            ->has('statuses')
        );
    }

    public function test_store_creates_member(): void
    {
        $response = $this->post(route('bo.members.store'), $this->validStoreData());

        $response->assertRedirect();
        $this->assertDatabaseHas('members', [
            'first_name' => 'Jean',
            'last_name' => 'Dupont',
            'email' => 'jean.dupont@example.com',
        ]);
    }

    public function test_store_creates_base_vouchers_for_active_member(): void
    {
        $this->createActiveSeasonWithBaseProducts();

        $response = $this->post(route('bo.members.store'), $this->validStoreData());

        $response->assertRedirect();
        $response->assertSessionHas('success', fn (string $message) => str_contains($message, '5 bon(s) de base créé(s)'));

        $member = Member::where('first_name', 'Jean')->sole();
        $this->assertSame(5, $member->vouchers()->count());
    }

    public function test_store_does_not_create_vouchers_for_passive_member(): void
    {
        $this->createActiveSeasonWithBaseProducts();

        $this->post(route('bo.members.store'), $this->validStoreData(['status' => 'passive']))->assertRedirect();

        $member = Member::where('first_name', 'Jean')->sole();
        $this->assertSame(0, $member->vouchers()->count());
    }

    public function test_store_warns_when_base_products_are_missing(): void
    {
        Season::factory()->create([
            'start_date' => now()->subMonth(),
            'end_date' => now()->addMonth(),
        ]);

        $response = $this->post(route('bo.members.store'), $this->validStoreData());

        $response->assertRedirect();
        $response->assertSessionHas('warning', fn (string $message) => str_contains($message, 'bons de base'));

        $member = Member::where('first_name', 'Jean')->sole();
        $this->assertSame(0, $member->vouchers()->count());
    }

    public function test_store_reports_sync_failure(): void
    {
        $davMock = Mockery::mock(DavServiceInterface::class);
        $davMock->shouldReceive('createContactFromMember')->andThrow(new \RuntimeException('DAV down'));
        $this->app->instance(DavServiceInterface::class, $davMock);

        $response = $this->post(route('bo.members.store'), $this->validStoreData());

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('members', ['first_name' => 'Jean', 'last_name' => 'Dupont']);
    }

    public function test_store_accepts_valid_canton(): void
    {
        $response = $this->post(route('bo.members.store'), $this->validStoreData(['canton' => 'VS']));

        $response->assertRedirect();
        $this->assertDatabaseHas('members', ['first_name' => 'Jean', 'canton' => 'VS']);
    }

    public function test_store_rejects_invalid_canton(): void
    {
        $response = $this->post(route('bo.members.store'), $this->validStoreData(['canton' => 'XX']));

        $response->assertSessionHasErrors('canton');
        $this->assertDatabaseMissing('members', ['first_name' => 'Jean']);
    }

    public function test_store_rejects_invalid_avs(): void
    {
        $response = $this->post(route('bo.members.store'), $this->validStoreData(['avs' => '1234']));

        $response->assertSessionHasErrors('avs');
        $this->assertDatabaseMissing('members', ['first_name' => 'Jean']);
    }

    public function test_member_manager_can_create_swiss_citizen_with_avs(): void
    {
        $this->actingAs($this->memberManagerWithoutSensitivePermission());

        $response = $this->post(route('bo.members.store'), $this->validStoreData([
            'is_swiss_citizen' => true,
            'avs' => '756.1234.5678.90',
        ]));

        $response->assertRedirect();
        $member = Member::where('first_name', 'Jean')->sole();

        $this->assertTrue($member->is_swiss_citizen);
        $this->assertSame('756.1234.5678.90', $member->avs);
    }

    public function test_member_manager_can_update_swiss_citizen_member(): void
    {
        $this->actingAs($this->memberManagerWithoutSensitivePermission());

        $member = Member::factory()->create([
            'first_name' => 'Jean',
            'is_swiss_citizen' => true,
            'avs' => null,
        ]);

        $response = $this->put(route('bo.members.update', $member), [
            'first_name' => 'Pierre',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('members', [
            'id' => $member->id,
            'first_name' => 'Pierre',
            'is_swiss_citizen' => true,
            'avs' => null,
        ]);
    }

    public function test_member_manager_update_ignores_avs_and_swiss_citizen(): void
    {
        $this->actingAs($this->memberManagerWithoutSensitivePermission());

        $member = Member::factory()->create([
            'first_name' => 'Jean',
            'avs' => '756.1234.5678.90',
            'is_swiss_citizen' => false,
        ]);

        $response = $this->put(route('bo.members.update', $member), [
            'first_name' => 'Pierre',
            'avs' => '756.0000.0000.00',
            'is_swiss_citizen' => true,
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $member->refresh();

        $this->assertSame('Pierre', $member->first_name);
        $this->assertSame('756.1234.5678.90', $member->avs);
        $this->assertFalse($member->is_swiss_citizen);
    }

    public function test_member_manager_update_with_empty_avs_does_not_clear_it(): void
    {
        $this->actingAs($this->memberManagerWithoutSensitivePermission());

        $member = Member::factory()->create([
            'avs' => '756.1234.5678.90',
            'is_swiss_citizen' => true,
        ]);

        $response = $this->put(route('bo.members.update', $member), [
            'first_name' => 'Pierre',
            'avs' => '',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $this->assertSame('756.1234.5678.90', $member->fresh()->avs);
        $this->assertTrue($member->fresh()->is_swiss_citizen);
    }

    public function test_store_rejects_duplicate_avs(): void
    {
        Member::factory()->create(['avs' => '756.1234.5678.90']);

        $response = $this->post(route('bo.members.store'), $this->validStoreData(['avs' => '756.1234.5678.90']));

        $response->assertSessionHasErrors('avs');
        $this->assertDatabaseMissing('members', ['first_name' => 'Jean']);
    }

    public function test_update_rejects_duplicate_avs(): void
    {
        Member::factory()->create(['avs' => '756.1234.5678.90']);
        $member = Member::factory()->create(['avs' => '756.0000.0000.00']);

        $response = $this->put(route('bo.members.update', $member), [
            'avs' => '756.1234.5678.90',
        ]);

        $response->assertSessionHasErrors('avs');
        $this->assertSame('756.0000.0000.00', $member->fresh()->avs);
    }

    public function test_update_accepts_unchanged_own_avs(): void
    {
        $member = Member::factory()->create(['avs' => '756.1234.5678.90']);

        $response = $this->put(route('bo.members.update', $member), [
            'avs' => '756.1234.5678.90',
            'first_name' => 'Pierre',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('members', [
            'id' => $member->id,
            'first_name' => 'Pierre',
        ]);
        $this->assertSame('756.1234.5678.90', $member->fresh()->avs);
    }

    public function test_store_requires_avs_for_swiss_citizen(): void
    {
        $response = $this->post(route('bo.members.store'), $this->validStoreData(['is_swiss_citizen' => true]));

        $response->assertSessionHasErrors('avs');
        $this->assertDatabaseMissing('members', ['first_name' => 'Jean']);
    }

    public function test_edit_returns_form(): void
    {
        $member = Member::factory()->create();

        $response = $this->get(route('bo.members.edit', $member));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('backOffice/Members/Edit')
            ->where('member.id', $member->id)
        );
    }

    public function test_update_modifies_member(): void
    {
        $member = Member::factory()->create(['first_name' => 'Jean']);

        $response = $this->put(route('bo.members.update', $member), [
            'first_name' => 'Pierre',
            'last_name' => $member->last_name,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('members', ['id' => $member->id, 'first_name' => 'Pierre']);
    }

    public function test_update_reports_sync_failure(): void
    {
        $davMock = Mockery::mock(DavServiceInterface::class);
        $davMock->shouldReceive('updateMember')->andReturn(false);
        $this->app->instance(DavServiceInterface::class, $davMock);

        $member = Member::factory()->create(['dav_uid' => 'uid-1']);

        $response = $this->put(route('bo.members.update', $member), [
            'first_name' => 'Pierre',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('members', ['id' => $member->id, 'first_name' => 'Pierre']);
    }

    public function test_update_accepts_valid_canton(): void
    {
        $member = Member::factory()->create(['canton' => 'VD']);

        $response = $this->put(route('bo.members.update', $member), [
            'first_name' => 'Jean',
            'last_name' => 'Dupont',
            'canton' => 'VS',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('members', ['id' => $member->id, 'canton' => 'VS']);
    }

    public function test_update_rejects_invalid_canton(): void
    {
        $member = Member::factory()->create(['canton' => 'VD']);

        $response = $this->put(route('bo.members.update', $member), [
            'first_name' => 'Jean',
            'last_name' => 'Dupont',
            'canton' => 'XX',
        ]);

        $response->assertSessionHasErrors('canton');
        $this->assertDatabaseHas('members', ['id' => $member->id, 'canton' => 'VD']);
    }

    public function test_update_rejects_invalid_avs(): void
    {
        $member = Member::factory()->create(['avs' => '756.1234.5678.90']);

        $response = $this->put(route('bo.members.update', $member), [
            'avs' => '1234',
        ]);

        $response->assertSessionHasErrors('avs');
        $this->assertSame('756.1234.5678.90', $member->fresh()->avs);
    }

    public function test_update_requires_avs_for_swiss_citizen(): void
    {
        $member = Member::factory()->create(['avs' => null]);

        $response = $this->put(route('bo.members.update', $member), [
            'is_swiss_citizen' => true,
            'avs' => '',
        ]);

        $response->assertSessionHasErrors('avs');
        $this->assertNull($member->fresh()->avs);
    }

    public function test_update_rejects_swiss_citizen_without_avs(): void
    {
        $member = Member::factory()->create(['avs' => null, 'is_swiss_citizen' => false]);

        $response = $this->put(route('bo.members.update', $member), [
            'is_swiss_citizen' => true,
        ]);

        $response->assertSessionHasErrors('avs');
        $this->assertFalse($member->fresh()->is_swiss_citizen);
    }

    public function test_update_allows_swiss_citizen_with_existing_avs(): void
    {
        $member = Member::factory()->create([
            'avs' => '756.1234.5678.90',
            'is_swiss_citizen' => false,
        ]);

        $response = $this->put(route('bo.members.update', $member), [
            'is_swiss_citizen' => true,
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $this->assertTrue($member->fresh()->is_swiss_citizen);
    }

    public function test_update_does_not_change_canton_when_only_tel_is_sent(): void
    {
        $member = Member::factory()->create(['canton' => 'VD']);

        $response = $this->put(route('bo.members.update', $member), [
            'tel' => '+41 21 123 45 67',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('members', [
            'id' => $member->id,
            'canton' => 'VD',
            'tel' => '+41 21 123 45 67',
        ]);
    }

    public function test_destroy_archives_member(): void
    {
        $member = Member::factory()->create();

        $response = $this->delete(route('bo.members.destroy', $member));

        $response->assertRedirect();
        $this->assertSoftDeleted('members', ['id' => $member->id]);
    }

    public function test_destroy_deletes_unused_vouchers_when_requested(): void
    {
        $member = Member::factory()->create();
        $voucher = Voucher::factory()->create(['member_id' => $member->id]);

        $response = $this->delete(route('bo.members.destroy', $member), ['delete_vouchers' => true]);

        $response->assertRedirect();
        $this->assertSoftDeleted('members', ['id' => $member->id]);
        $this->assertSoftDeleted('vouchers', ['id' => $voucher->id]);
    }

    public function test_destroy_keeps_used_vouchers(): void
    {
        $member = Member::factory()->create();
        $voucher = Voucher::factory()->create(['member_id' => $member->id]);
        $ticket = Ticket::factory()->create();
        TicketItem::factory()->create(['ticket_id' => $ticket->id, 'voucher_id' => $voucher->id]);

        $response = $this->delete(route('bo.members.destroy', $member), ['delete_vouchers' => true]);

        $response->assertRedirect();
        $this->assertSoftDeleted('members', ['id' => $member->id]);
        $this->assertDatabaseHas('vouchers', ['id' => $voucher->id, 'deleted_at' => null]);
    }

    public function test_destroy_deletes_voucher_with_only_refunded_item(): void
    {
        $member = Member::factory()->create();
        $voucher = Voucher::factory()->create(['member_id' => $member->id]);
        $ticket = Ticket::factory()->create();
        $item = TicketItem::factory()->create(['ticket_id' => $ticket->id, 'voucher_id' => $voucher->id]);
        $item->delete();

        $response = $this->delete(route('bo.members.destroy', $member), ['delete_vouchers' => true]);

        $response->assertRedirect();
        $this->assertSoftDeleted('members', ['id' => $member->id]);
        $this->assertSoftDeleted('vouchers', ['id' => $voucher->id]);
    }

    public function test_destroy_unused_vouchers_deletes_all_in_one_request(): void
    {
        $member = Member::factory()->create();
        $vouchers = Voucher::factory()->count(4)->create(['member_id' => $member->id]);

        $response = $this->delete(route('bo.members.destroy-unused-vouchers', $member));

        $response->assertRedirect();
        $response->assertSessionHas('success', '4 bon(s) inutilisé(s) supprimé(s).');

        foreach ($vouchers as $voucher) {
            $this->assertSoftDeleted('vouchers', ['id' => $voucher->id]);
        }
    }

    public function test_destroy_unused_vouchers_keeps_used_vouchers(): void
    {
        $member = Member::factory()->create();
        $used = Voucher::factory()->create(['member_id' => $member->id]);
        $ticket = Ticket::factory()->create();
        TicketItem::factory()->create(['ticket_id' => $ticket->id, 'voucher_id' => $used->id]);

        $this->delete(route('bo.members.destroy-unused-vouchers', $member))->assertRedirect();

        $this->assertDatabaseHas('vouchers', ['id' => $used->id, 'deleted_at' => null]);
    }

    public function test_destroy_unused_vouchers_does_not_touch_other_members(): void
    {
        $member = Member::factory()->create();
        $other = Member::factory()->create();
        $otherVoucher = Voucher::factory()->create(['member_id' => $other->id]);

        $this->delete(route('bo.members.destroy-unused-vouchers', $member))->assertRedirect();

        $this->assertDatabaseHas('vouchers', ['id' => $otherVoucher->id, 'deleted_at' => null]);
    }

    public function test_destroy_unused_vouchers_requires_manage_vouchers(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('access backoffice', 'manage members');
        $this->actingAs($user);

        $member = Member::factory()->create();
        Voucher::factory()->create(['member_id' => $member->id]);

        $this->delete(route('bo.members.destroy-unused-vouchers', $member))->assertForbidden();
    }

    public function test_destroy_unused_vouchers_rejects_anonymized_member(): void
    {
        $member = Member::factory()->create(['anonymized_at' => now()]);
        $voucher = Voucher::factory()->create(['member_id' => $member->id]);

        $response = $this->delete(route('bo.members.destroy-unused-vouchers', $member));

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('vouchers', ['id' => $voucher->id, 'deleted_at' => null]);
    }

    public function test_show_marks_refunded_voucher_as_unused(): void
    {
        $member = Member::factory()->create();
        $voucher = Voucher::factory()->create(['member_id' => $member->id]);
        $ticket = Ticket::factory()->create();
        $item = TicketItem::factory()->create(['ticket_id' => $ticket->id, 'voucher_id' => $voucher->id]);
        $item->delete();

        $response = $this->get(route('bo.members.show', $member));

        $response->assertInertia(fn (Assert $page) => $page
            ->has('usedVouchers', 0)
            ->has('unusedVouchers', 1)
        );
    }

    public function test_destroy_with_delete_vouchers_requires_manage_vouchers(): void
    {
        $this->actingAs($this->memberManagerWithoutSensitivePermission());

        $member = Member::factory()->create();
        Voucher::factory()->create(['member_id' => $member->id]);

        $response = $this->delete(route('bo.members.destroy', $member), ['delete_vouchers' => true]);

        $response->assertForbidden();
        $this->assertDatabaseHas('members', ['id' => $member->id, 'deleted_at' => null]);
    }

    public function test_show_passes_can_delete_vouchers_flag(): void
    {
        $adminResponse = $this->get(route('bo.members.show', Member::factory()->create()));
        $adminResponse->assertInertia(fn (Assert $page) => $page
            ->where('canDeleteVouchers', true)
        );

        $this->actingAs($this->memberManagerWithoutSensitivePermission());
        $managerResponse = $this->get(route('bo.members.show', Member::factory()->create()));
        $managerResponse->assertInertia(fn (Assert $page) => $page
            ->where('canDeleteVouchers', false)
        );
    }

    public function test_restore_restores_member(): void
    {
        $member = Member::factory()->archived()->create();

        $response = $this->post(route('bo.members.restore', $member));

        $response->assertRedirect();
        $this->assertDatabaseHas('members', ['id' => $member->id, 'deleted_at' => null]);
    }

    public function test_force_delete_requires_confirmation(): void
    {
        $member = Member::factory()->create(['first_name' => 'Jean', 'last_name' => 'Dupont']);

        $response = $this->delete(route('bo.members.force-delete', $member), [
            'confirmation' => 'wrong',
        ]);

        $response->assertSessionHasErrors('confirmation');
        $this->assertDatabaseHas('members', ['id' => $member->id]);
    }

    public function test_force_delete_hard_deletes_without_vouchers(): void
    {
        $member = Member::factory()->create(['first_name' => 'Jean', 'last_name' => 'Dupont']);

        $response = $this->delete(route('bo.members.force-delete', $member), [
            'confirmation' => 'Jean Dupont',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseMissing('members', ['id' => $member->id]);
    }

    public function test_force_delete_anonymizes_when_vouchers_exist(): void
    {
        $member = Member::factory()->create(['first_name' => 'Jean', 'last_name' => 'Dupont']);
        Voucher::factory()->create(['member_id' => $member->id]);

        $response = $this->delete(route('bo.members.force-delete', $member), [
            'confirmation' => 'Jean Dupont',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('members', [
            'id' => $member->id,
            'first_name' => '[Deleted]',
            'email' => null,
        ]);
        $this->assertNotNull($member->fresh()->anonymized_at);
    }

    public function test_force_delete_anonymize_force_deletes_trashed_vouchers(): void
    {
        $member = Member::factory()->create(['first_name' => 'Jean', 'last_name' => 'Dupont']);
        $voucher = Voucher::factory()->create(['member_id' => $member->id]);
        $voucher->delete();

        $this->delete(route('bo.members.force-delete', $member), [
            'confirmation' => 'Jean Dupont',
        ])->assertRedirect();

        $this->assertNotNull($member->fresh()->anonymized_at);
        $this->assertDatabaseMissing('vouchers', ['id' => $voucher->id]);
    }

    public function test_force_delete_anonymize_deletes_live_unused_vouchers(): void
    {
        $member = Member::factory()->create(['first_name' => 'Jean', 'last_name' => 'Dupont']);
        $voucher = Voucher::factory()->create(['member_id' => $member->id]);

        $this->delete(route('bo.members.force-delete', $member), [
            'confirmation' => 'Jean Dupont',
        ])->assertRedirect();

        $this->assertNotNull($member->fresh()->anonymized_at);
        $this->assertDatabaseMissing('vouchers', ['id' => $voucher->id]);
    }

    public function test_force_delete_anonymize_keeps_used_vouchers(): void
    {
        $member = Member::factory()->create(['first_name' => 'Jean', 'last_name' => 'Dupont']);
        $voucher = Voucher::factory()->create(['member_id' => $member->id]);
        $ticket = Ticket::factory()->create();
        TicketItem::factory()->create(['ticket_id' => $ticket->id, 'voucher_id' => $voucher->id]);

        $this->delete(route('bo.members.force-delete', $member), [
            'confirmation' => 'Jean Dupont',
        ])->assertRedirect();

        $this->assertNotNull($member->fresh()->anonymized_at);
        $this->assertDatabaseHas('vouchers', ['id' => $voucher->id, 'deleted_at' => null]);
    }

    public function test_force_delete_anonymizes_when_tickets_exist(): void
    {
        $member = Member::factory()->create(['first_name' => 'Jean', 'last_name' => 'Dupont']);
        Ticket::factory()->create(['member_id' => $member->id]);

        $response = $this->delete(route('bo.members.force-delete', $member), [
            'confirmation' => 'Jean Dupont',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('members', [
            'id' => $member->id,
            'first_name' => '[Deleted]',
        ]);
    }

    public function test_force_delete_anonymizes_a_campaign_member_and_their_billing_profile(): void
    {
        $campaignMember = MembershipFeeCampaignMember::factory()->create();
        $member = $campaignMember->member;

        $this->delete(route('bo.members.force-delete', $member), [
            'confirmation' => trim($member->first_name.' '.$member->last_name),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertNotNull(Member::withTrashed()->findOrFail($member->id)->anonymized_at);
        $this->assertModelExists($campaignMember);
        $this->assertDatabaseHas('billing_customers', [
            'id' => $campaignMember->billing_customer_id,
            'first_name' => '[Deleted]',
            'last_name' => '',
            'address' => '',
            'email' => null,
            'phone' => null,
            'sync_with_member' => false,
        ]);
        $this->assertDatabaseMissing('invoicing_audit_logs', [
            'auditable_type' => 'billing_customer',
            'auditable_id' => $campaignMember->billing_customer_id,
        ]);
    }

    public function test_force_delete_keeps_the_billing_profile_of_an_invoiced_member(): void
    {
        $member = Member::factory()->create(['first_name' => 'Jean', 'last_name' => 'Dupont']);
        $customer = BillingCustomer::factory()->forMember($member)->create(['last_name' => 'Dupont', 'address' => 'Rue du Lac 4']);
        Invoice::factory()->create(['billing_customer_id' => $customer->id]);

        $this->delete(route('bo.members.force-delete', $member), [
            'confirmation' => 'Jean Dupont',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertNotNull($member->fresh()->anonymized_at);
        $this->assertDatabaseHas('billing_customers', [
            'id' => $customer->id,
            'last_name' => 'Dupont',
            'address' => 'Rue du Lac 4',
            'sync_with_member' => false,
        ]);
    }

    public function test_force_delete_removes_an_unused_billing_profile(): void
    {
        $member = Member::factory()->create(['first_name' => 'Jean', 'last_name' => 'Dupont']);
        $customer = BillingCustomer::factory()->forMember($member)->create();

        $this->delete(route('bo.members.force-delete', $member), [
            'confirmation' => 'Jean Dupont',
        ])->assertRedirect();

        $this->assertDatabaseMissing('members', ['id' => $member->id]);
        $this->assertModelMissing($customer);
    }

    public function test_force_delete_purges_activity_logs(): void
    {
        $member = Member::factory()->create(['first_name' => 'Jean', 'last_name' => 'Dupont']);
        $member->update(['first_name' => 'Pierre']);

        $this->assertDatabaseCount('activity_logs', 2);

        $this->delete(route('bo.members.force-delete', $member), [
            'confirmation' => 'Pierre Dupont',
        ]);

        $this->assertDatabaseCount('activity_logs', 1);
        $this->assertDatabaseHas('activity_logs', [
            'model' => Member::class,
            'model_id' => $member->id,
            'action' => 'deleted',
        ]);
    }

    public function test_force_delete_anonymize_writes_anonymized_audit_action(): void
    {
        $member = Member::factory()->create(['first_name' => 'Jean', 'last_name' => 'Dupont']);
        Voucher::factory()->create(['member_id' => $member->id]);

        $this->delete(route('bo.members.force-delete', $member), [
            'confirmation' => 'Jean Dupont',
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'model' => Member::class,
            'model_id' => $member->id,
            'action' => 'anonymized',
        ]);
    }

    public function test_retry_dav_delete_clears_uid_for_anonymized_member(): void
    {
        $member = Member::factory()->create([
            'anonymized_at' => now(),
            'dav_uid' => 'uid-1',
            'dav_synced_snapshot' => ['email' => 'jean@example.com'],
            'dav_sync_error' => 'DAV down',
        ]);

        $response = $this->post(route('bo.members.retry-dav-delete', $member));

        $response->assertRedirect(route('bo.members.show', $member));
        $response->assertSessionHas('success');

        $member->refresh();
        $this->assertNull($member->dav_uid);
        $this->assertNull($member->dav_synced_snapshot);
        $this->assertNull($member->dav_sync_error);
    }

    public function test_retry_dav_delete_reports_failure(): void
    {
        $davMock = Mockery::mock(DavServiceInterface::class);
        $davMock->shouldReceive('deleteMember')->once()->andReturn(false);
        $this->app->instance(DavServiceInterface::class, $davMock);

        $member = Member::factory()->create([
            'anonymized_at' => now(),
            'dav_uid' => 'uid-1',
        ]);

        $response = $this->post(route('bo.members.retry-dav-delete', $member));

        $response->assertRedirect(route('bo.members.show', $member));
        $response->assertSessionHas('error');
        $this->assertSame('uid-1', $member->fresh()->dav_uid);
    }

    public function test_retry_dav_delete_is_forbidden_for_non_anonymized_member(): void
    {
        $davMock = Mockery::mock(DavServiceInterface::class);
        $davMock->shouldNotReceive('deleteMember');
        $this->app->instance(DavServiceInterface::class, $davMock);

        $member = Member::factory()->create(['dav_uid' => 'uid-1']);

        $response = $this->post(route('bo.members.retry-dav-delete', $member));

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertSame('uid-1', $member->fresh()->dav_uid);
    }

    public function test_force_delete_blocks_anonymized_member(): void
    {
        $member = Member::factory()->create(['anonymized_at' => now()]);

        $response = $this->delete(route('bo.members.force-delete', $member), [
            'confirmation' => trim($member->first_name.' '.$member->last_name),
        ]);

        $response->assertSessionHas('error');
        $this->assertDatabaseHas('members', ['id' => $member->id]);
    }

    public function test_sync_retries_member(): void
    {
        $member = Member::factory()->create(['dav_uid' => 'uid-1']);

        $response = $this->post(route('bo.members.sync', $member));

        $response->assertRedirect();
        $response->assertSessionHas('success');
    }

    public function test_requires_manage_members_permission(): void
    {
        $user = User::factory()->create();
        $user->assignRole('cashier');
        $this->actingAs($user);

        $response = $this->get(route('bo.members.index'));

        $response->assertForbidden();
    }

    public function test_show_returns_member(): void
    {
        $member = Member::factory()->create();

        $response = $this->get(route('bo.members.show', $member));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('backOffice/Members/Show')
            ->where('member.id', $member->id)
        );
    }

    public function test_show_does_not_expose_plain_avs(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('access backoffice');
        $user->givePermissionTo('manage members');
        $this->actingAs($user);

        $member = Member::factory()->create(['avs' => '756.1234.5678.90']);

        $response = $this->get(route('bo.members.show', $member));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('member.avs_masked', '756.***.***.90')
            ->missing('member.avs')
        );
    }

    public function test_show_links_registration(): void
    {
        $member = Member::factory()->create();
        $registration = MemberRegistration::create(['member_id' => $member->id]);

        $response = $this->get(route('bo.members.show', $member));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('member.registration.id', $registration->id)
        );
    }

    public function test_show_reveals_sensitive_data_with_permission(): void
    {
        $member = Member::factory()->create([
            'email' => 'jean.dupont@example.com',
            'avs' => '756.1234.5678.90',
        ]);

        $response = $this->get(route('bo.members.show', $member));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('member.email', 'jean.dupont@example.com')
            ->where('member.avs', '756.1234.5678.90')
        );
    }

    public function test_show_does_not_reveal_sensitive_data_without_permission(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('access backoffice');
        $user->givePermissionTo('manage members');
        $this->actingAs($user);

        $member = Member::factory()->create([
            'email' => 'jean.dupont@example.com',
            'avs' => '756.1234.5678.90',
        ]);

        $response = $this->get(route('bo.members.show', $member));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('member.email', 'jean.dupont@example.com')
            ->missing('member.avs')
            ->where('member.avs_masked', '756.***.***.90')
        );
    }

    public function test_edit_shows_email_but_hides_avs_without_permission(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('access backoffice');
        $user->givePermissionTo('manage members');
        $this->actingAs($user);

        $member = Member::factory()->create([
            'email' => 'jean.dupont@example.com',
            'avs' => '756.1234.5678.90',
        ]);

        $response = $this->get(route('bo.members.edit', $member));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('member.email', 'jean.dupont@example.com')
            ->missing('member.avs')
        );
    }

    public function test_update_changes_email_but_not_avs_without_permission(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('access backoffice');
        $user->givePermissionTo('manage members');
        $this->actingAs($user);

        $member = Member::factory()->create([
            'email' => 'jean.dupont@example.com',
            'avs' => '756.1234.5678.90',
        ]);

        $response = $this->put(route('bo.members.update', $member), [
            'first_name' => 'Pierre',
            'email' => 'pierre@example.com',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('members', [
            'id' => $member->id,
            'first_name' => 'Pierre',
            'email' => 'pierre@example.com',
        ]);
        $this->assertSame('756.1234.5678.90', $member->fresh()->avs);
    }

    public function test_force_delete_anonymizes_clears_dav_snapshot(): void
    {
        $member = Member::factory()->create([
            'first_name' => 'Jean',
            'last_name' => 'Dupont',
            'dav_synced_snapshot' => ['email' => 'jean.dupont@example.com'],
            'dav_sync_error' => 'DAV down',
        ]);
        Voucher::factory()->create(['member_id' => $member->id]);

        $this->delete(route('bo.members.force-delete', $member), [
            'confirmation' => 'Jean Dupont',
        ]);

        $member->refresh();
        $this->assertNull($member->dav_synced_snapshot);
        $this->assertNull($member->dav_sync_error);
    }

    public function test_force_delete_sends_dav_failure_mail(): void
    {
        Mail::fake();

        $davMock = Mockery::mock(DavServiceInterface::class);
        $davMock->shouldReceive('deleteMember')->once()->andReturn(false);
        $this->app->instance(DavServiceInterface::class, $davMock);

        $member = Member::factory()->create([
            'first_name' => 'Jean',
            'last_name' => 'Dupont',
            'dav_uid' => 'uid-1',
        ]);

        $this->delete(route('bo.members.force-delete', $member), [
            'confirmation' => 'Jean Dupont',
        ])->assertRedirect()->assertSessionHas('error');

        Mail::assertSent(MemberDavSyncFailed::class);
    }

    public function test_force_delete_anonymize_clears_dav_link_after_contact_delete(): void
    {
        $davMock = Mockery::mock(DavServiceInterface::class);
        $davMock->shouldReceive('deleteMember')->once()->andReturn(true);
        $this->app->instance(DavServiceInterface::class, $davMock);

        $member = Member::factory()->create([
            'first_name' => 'Jean',
            'last_name' => 'Dupont',
            'dav_uid' => 'uid-1',
            'dav_synced_snapshot' => ['email' => 'jean.dupont@example.com'],
        ]);
        Voucher::factory()->create(['member_id' => $member->id]);

        $this->delete(route('bo.members.force-delete', $member), [
            'confirmation' => 'Jean Dupont',
        ])->assertRedirect();

        $member->refresh();

        $this->assertNotNull($member->anonymized_at);
        $this->assertNull($member->dav_uid);
        $this->assertNull($member->dav_synced_snapshot);
    }

    public function test_destroy_keeps_vouchers_by_default(): void
    {
        $member = Member::factory()->create();
        $voucher = Voucher::factory()->create(['member_id' => $member->id]);

        $response = $this->delete(route('bo.members.destroy', $member));

        $response->assertRedirect();
        $this->assertDatabaseHas('vouchers', ['id' => $voucher->id, 'deleted_at' => null]);
    }

    public function test_destroy_reports_dav_failure(): void
    {
        $davMock = Mockery::mock(DavServiceInterface::class);
        $davMock->shouldReceive('updateMember')->andReturn(false);
        $this->app->instance(DavServiceInterface::class, $davMock);

        $member = Member::factory()->create(['dav_uid' => 'uid-1']);

        $response = $this->delete(route('bo.members.destroy', $member));

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertSoftDeleted('members', ['id' => $member->id]);
    }

    public function test_restore_reports_dav_failure(): void
    {
        $davMock = Mockery::mock(DavServiceInterface::class);
        $davMock->shouldReceive('updateMember')->andReturn(false);
        $this->app->instance(DavServiceInterface::class, $davMock);

        $member = Member::factory()->archived()->create(['dav_uid' => 'uid-1']);

        $response = $this->post(route('bo.members.restore', $member));

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('members', ['id' => $member->id, 'deleted_at' => null]);
    }

    public function test_restore_does_not_restore_vouchers(): void
    {
        $member = Member::factory()->archived()->create();
        $voucher = Voucher::factory()->create(['member_id' => $member->id]);
        $voucher->delete();

        $response = $this->post(route('bo.members.restore', $member));

        $response->assertRedirect();
        $this->assertDatabaseHas('members', ['id' => $member->id, 'deleted_at' => null]);
        $this->assertSoftDeleted('vouchers', ['id' => $voucher->id]);
    }

    public function test_index_searches_by_email(): void
    {
        Member::factory()->create(['email' => 'jean.dupont@example.com']);
        Member::factory()->create(['email' => 'zoe@example.com']);

        $response = $this->get(route('bo.members.index', ['search' => 'jean.dupont']));

        $response->assertInertia(fn (Assert $page) => $page
            ->has('members.data', 1)
            ->where('members.data.0.email', 'jean.dupont@example.com')
        );
    }

    public function test_index_does_not_expose_dav_synced_snapshot(): void
    {
        Member::factory()->create([
            'dav_synced_snapshot' => ['email' => 'jean.dupont@example.com'],
        ]);

        $response = $this->get(route('bo.members.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->missing('members.data.0.dav_synced_snapshot')
        );
    }

    public function test_index_does_not_expose_registration_form_data(): void
    {
        $member = Member::factory()->create();
        MemberRegistration::create([
            'member_id' => $member->id,
            'form_data' => ['avs' => '756.1234.5678.90'],
        ]);

        $response = $this->get(route('bo.members.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->missing('members.data.0.registration.form_data')
        );
    }

    public function test_show_passes_registration_snapshot_with_permission(): void
    {
        $member = Member::factory()->create();
        MemberRegistration::create([
            'member_id' => $member->id,
            'form_data' => [
                'first_name' => 'Jean',
                'email' => 'jean.dupont@example.com',
                'avs' => '756.1234.5678.90',
            ],
        ]);

        $response = $this->get(route('bo.members.show', $member));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('registrationSnapshot.email', 'jean.dupont@example.com')
            ->where('registrationSnapshot.avs', '756.1234.5678.90')
        );
    }

    public function test_show_hides_registration_snapshot_without_permission(): void
    {
        $this->actingAs($this->memberManagerWithoutSensitivePermission());

        $member = Member::factory()->create();
        MemberRegistration::create([
            'member_id' => $member->id,
            'form_data' => ['email' => 'jean.dupont@example.com'],
        ]);

        $response = $this->get(route('bo.members.show', $member));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('registrationSnapshot', null)
        );
    }

    public function test_show_includes_refunded_tickets(): void
    {
        $member = Member::factory()->create();
        $ticket = Ticket::factory()->create(['member_id' => $member->id]);
        $ticket->delete();

        $response = $this->get(route('bo.members.show', $member));

        $response->assertInertia(fn (Assert $page) => $page
            ->has('member.tickets', 1)
            ->where('member.tickets.0.id', $ticket->id)
        );
    }

    public function test_show_passes_dav_synced_at(): void
    {
        $member = Member::factory()->create(['dav_synced_at' => now()]);

        $response = $this->get(route('bo.members.show', $member));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('member.dav_synced_at', fn ($value) => $value !== null)
        );
    }

    public function test_show_passes_unused_vouchers_for_all_seasons(): void
    {
        $member = Member::factory()->create();
        Voucher::factory()->count(2)->create(['member_id' => $member->id]);

        $response = $this->get(route('bo.members.show', $member));

        $response->assertInertia(fn (Assert $page) => $page
            ->has('unusedVouchers', 2)
        );
    }

    public function test_show_does_not_expose_registration_form_data(): void
    {
        $member = Member::factory()->create();
        MemberRegistration::create([
            'member_id' => $member->id,
            'form_data' => ['avs' => '756.1234.5678.90'],
        ]);

        $response = $this->get(route('bo.members.show', $member));

        $response->assertInertia(fn (Assert $page) => $page
            ->missing('member.registration.form_data')
        );
    }

    /** @return array<string, mixed> */
    private function validStoreData(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Jean',
            'last_name' => 'Dupont',
            'email' => 'jean.dupont@example.com',
            'is_swiss_citizen' => false,
            'tel' => '+41 21 123 45 67',
            'street' => 'Rue du Marché 1',
            'npa' => '1003',
            'city' => 'Lausanne',
            'canton' => 'VD',
            'country' => 'Suisse',
            'status' => 'active',
        ], $overrides);
    }

    private function createActiveSeasonWithBaseProducts(): void
    {
        Season::factory()->create([
            'start_date' => now()->subMonth(),
            'end_date' => now()->addMonth(),
        ]);

        Product::factory()->create(['name' => 'Tir du jeudi']);
        Product::factory()->create(['name' => 'Ouverture']);
        Product::factory()->create(['name' => 'Challenge "La Gouille"']);
    }

    private function memberManagerWithoutSensitivePermission(): User
    {
        $user = User::factory()->create();
        $user->assignRole('member manager');

        return $user;
    }
}
