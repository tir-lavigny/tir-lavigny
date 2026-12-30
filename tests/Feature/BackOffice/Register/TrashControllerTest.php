<?php

namespace Tests\Feature\BackOffice\Register;

use App\Domains\Catalog\Models\Category;
use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Models\Ticket;
use App\Domains\Register\Models\TicketItem;
use App\Domains\Register\Models\Voucher;
use App\Models\Member;
use App\Models\User;
use App\Services\DavServiceInterface;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Tests\TestCase;

class TrashControllerTest extends TestCase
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
        $davMock->shouldReceive('deleteMember')->andReturn(true);
        $this->app->instance(DavServiceInterface::class, $davMock);
    }

    public function test_index_returns_trash_page(): void
    {
        $response = $this->get(route('bo.register.trash.index'));

        $response->assertOk();
    }

    public function test_index_shows_trashed_categories(): void
    {
        $category = Category::factory()->create();
        $category->delete();

        $response = $this->get(route('bo.register.trash.index'));

        $response->assertOk();
        $this->assertSoftDeleted('categories', ['id' => $category->id]);
    }

    public function test_index_shows_trashed_products(): void
    {
        $product = Product::factory()->create();
        $product->delete();

        $response = $this->get(route('bo.register.trash.index'));

        $response->assertOk();
    }

    public function test_index_shows_trashed_seasons(): void
    {
        $season = Season::factory()->create();
        $season->delete();

        $response = $this->get(route('bo.register.trash.index'));

        $response->assertOk();
    }

    public function test_index_shows_trashed_tickets(): void
    {
        $ticket = Ticket::factory()->create();
        $ticket->delete();

        $response = $this->get(route('bo.register.trash.index'));

        $response->assertOk();
    }

    public function test_index_includes_archived_member_name_for_tickets(): void
    {
        $member = Member::factory()->archived()->create(['first_name' => 'Archivé', 'last_name' => 'Membre']);
        $ticket = Ticket::factory()->create(['member_id' => $member->id]);
        $ticket->delete();

        $response = $this->get(route('bo.register.trash.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('tickets.data.0.member.first_name', 'Archivé')
        );
    }

    public function test_index_shows_trashed_vouchers(): void
    {
        $voucher = Voucher::factory()->create();
        $voucher->delete();

        $response = $this->get(route('bo.register.trash.index'));

        $response->assertOk();
    }

    public function test_index_excludes_anonymized_members_from_filter(): void
    {
        $anonymized = Member::factory()->archived()->create(['anonymized_at' => now()]);
        $archived = Member::factory()->archived()->create();

        $response = $this->get(route('bo.register.trash.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('allMembers', function ($members) use ($anonymized, $archived) {
                $ids = collect($members)->pluck('id');

                return ! $ids->contains($anonymized->id) && $ids->contains($archived->id);
            })
        );
    }

    public function test_index_hides_vouchers_of_anonymized_members(): void
    {
        $member = Member::factory()->archived()->create(['anonymized_at' => now()]);
        $voucher = Voucher::factory()->create(['member_id' => $member->id]);
        $voucher->delete();

        $response = $this->get(route('bo.register.trash.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('vouchers.data', fn ($data) => ! collect($data)->pluck('id')->contains($voucher->id))
        );
    }

    public function test_cannot_restore_voucher_of_anonymized_member(): void
    {
        $member = Member::factory()->archived()->create(['anonymized_at' => now()]);
        $voucher = Voucher::factory()->create(['member_id' => $member->id]);
        $voucher->delete();

        $response = $this->postJson(route('bo.register.trash.restore', [
            'type' => 'voucher',
            'id' => $voucher->id,
            'confirm' => true,
        ]));

        $response->assertStatus(302);
        $response->assertSessionHas('error');
        $this->assertSoftDeleted('vouchers', ['id' => $voucher->id]);
    }

    public function test_restore_preview_returns_the_refusal_reason_as_json(): void
    {
        $member = Member::factory()->archived()->create();
        $voucher = Voucher::factory()->create(['member_id' => $member->id]);
        $voucher->delete();

        $this->postJson(route('bo.register.trash.restore', ['type' => 'voucher', 'id' => $voucher->id]))
            ->assertUnprocessable()
            ->assertJson(['message' => 'Restaurez d\'abord le membre avant de restaurer ce bon.']);
    }

    public function test_cannot_restore_voucher_of_archived_member(): void
    {
        $member = Member::factory()->archived()->create();
        $voucher = Voucher::factory()->create(['member_id' => $member->id]);
        $voucher->delete();

        $response = $this->postJson(route('bo.register.trash.restore', [
            'type' => 'voucher',
            'id' => $voucher->id,
            'confirm' => true,
        ]));

        $response->assertStatus(302);
        $response->assertSessionHas('error', 'Restaurez d\'abord le membre avant de restaurer ce bon.');
        $this->assertSoftDeleted('vouchers', ['id' => $voucher->id]);
    }

    public function test_index_filters_vouchers_by_member(): void
    {
        $member = Member::factory()->create();
        $voucher = Voucher::factory()->create(['member_id' => $member->id]);
        $voucher->delete();

        $otherMember = Member::factory()->create();
        $otherVoucher = Voucher::factory()->create(['member_id' => $otherMember->id]);
        $otherVoucher->delete();

        $response = $this->get(route('bo.register.trash.index').'?member_id='.$member->id);

        $response->assertOk();
    }

    public function test_restore_preview_returns_cascade_info(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);
        $category->delete();

        $response = $this->postJson(route('bo.register.trash.restore', ['type' => 'category', 'id' => $category->id]));

        $response->assertOk();
        $response->assertJsonStructure([
            'item' => ['id', 'name', 'type', 'deleted_at'],
            'will_restore',
        ]);
    }

    public function test_restore_preview_returns_correct_children_counts(): void
    {
        $category = Category::factory()->create();
        Product::factory()->count(2)->create(['category_id' => $category->id]);
        $category->delete();

        $response = $this->postJson(route('bo.register.trash.restore', ['type' => 'category', 'id' => $category->id]));

        $response->assertOk();
        $response->assertJson([
            'will_restore' => [
                ['type' => 'product', 'count' => 2, 'label' => '2 produit(s) supprimé(s)'],
            ],
        ]);
    }

    public function test_restore_preview_leaves_out_the_products_already_active(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);
        $category->delete();
        $product->refresh()->restore();

        $this->postJson(route('bo.register.trash.restore', ['type' => 'category', 'id' => $category->id]))
            ->assertOk()
            ->assertJsonPath('will_restore', []);
    }

    public function test_restore_preview_of_a_product_promises_nothing_about_its_vouchers(): void
    {
        $voucher = Voucher::factory()->create();
        $product = $voucher->product;
        $voucher->delete();
        $product->delete();

        $this->postJson(route('bo.register.trash.restore', ['type' => 'product', 'id' => $product->id]))
            ->assertOk()
            ->assertJsonPath('will_restore', []);

        $this->post(route('bo.register.trash.restore', ['type' => 'product', 'id' => $product->id, 'confirm' => true]));
        $this->assertNotSoftDeleted($product);
        $this->assertSoftDeleted($voucher);
    }

    public function test_restore_with_confirm_restores_category_and_products(): void
    {
        $category = Category::factory()->create();
        Product::factory()->count(2)->create(['category_id' => $category->id]);
        $category->delete();

        $this->assertSoftDeleted('categories', ['id' => $category->id]);

        $response = $this->postJson(route('bo.register.trash.restore', ['type' => 'category', 'id' => $category->id, 'confirm' => true]));

        $response->assertRedirect();
        $this->assertDatabaseHas('categories', ['id' => $category->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('products', ['category_id' => $category->id, 'deleted_at' => null]);
    }

    public function test_restore_ticket_returns_422(): void
    {
        $ticket = Ticket::factory()->create();
        $ticketItem = TicketItem::factory()->create(['ticket_id' => $ticket->id]);
        $ticket->delete();

        $this->assertSoftDeleted('tickets', ['id' => $ticket->id]);
        $this->assertSoftDeleted('ticket_items', ['id' => $ticketItem->id]);

        $response = $this->postJson(route('bo.register.trash.restore', ['type' => 'ticket', 'id' => $ticket->id, 'confirm' => true]));

        $response->assertStatus(302);
        $response->assertSessionHas('error');
        $this->assertSoftDeleted('tickets', ['id' => $ticket->id]);
        $this->assertSoftDeleted('ticket_items', ['id' => $ticketItem->id]);
    }

    public function test_restore_returns_404_for_nonexistent_item(): void
    {
        $response = $this->postJson(route('bo.register.trash.restore', ['type' => 'category', 'id' => 999999]));

        $response->assertNotFound();
    }

    public function test_restore_returns_422_for_invalid_type(): void
    {
        $response = $this->postJson(route('bo.register.trash.restore', ['type' => 'invalid', 'id' => 1]));

        $response->assertStatus(422);
    }

    public function test_force_delete_allows_leaf_nodes(): void
    {
        $product = Product::factory()->create();
        $product->delete();

        $response = $this->deleteJson(route('bo.register.trash.force-delete', ['type' => 'product', 'id' => $product->id]));

        $response->assertRedirect();
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }

    public function test_force_delete_product_allowed_when_no_children(): void
    {
        $product = Product::factory()->create();
        $product->delete();

        $response = $this->deleteJson(route('bo.register.trash.force-delete', ['type' => 'product', 'id' => $product->id]));

        $response->assertRedirect();
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }

    public function test_force_delete_blocks_category_with_products(): void
    {
        $category = Category::factory()->create();
        Product::factory()->create(['category_id' => $category->id]);
        $category->delete();

        $response = $this->deleteJson(route('bo.register.trash.force-delete', ['type' => 'category', 'id' => $category->id]));

        $response->assertStatus(302);
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('categories', ['id' => $category->id]);
    }

    public function test_force_delete_blocks_ticket_with_items(): void
    {
        $ticket = Ticket::factory()->create();
        TicketItem::factory()->create(['ticket_id' => $ticket->id]);
        $ticket->delete();

        $response = $this->deleteJson(route('bo.register.trash.force-delete', ['type' => 'ticket', 'id' => $ticket->id]));

        $response->assertStatus(302);
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id]);
    }

    public function test_force_delete_season_blocks_with_operating_days(): void
    {
        $season = Season::factory()->create();
        $season->delete();
        DB::table('operating_days')->insert([
            'season_id' => $season->id,
            'date' => now()->toDateString(),
            'started_at' => now(),
        ]);

        $response = $this->deleteJson(route('bo.register.trash.force-delete', ['type' => 'season', 'id' => $season->id]));

        $response->assertStatus(302);
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('seasons', ['id' => $season->id]);
    }

    public function test_force_delete_season_blocks_with_vouchers(): void
    {
        $season = Season::factory()->create();
        $member = Member::factory()->create();
        $product = Product::factory()->create();
        $season->delete();
        Voucher::factory()->create([
            'season_id' => $season->id,
            'member_id' => $member->id,
            'product_id' => $product->id,
        ]);

        $response = $this->deleteJson(route('bo.register.trash.force-delete', ['type' => 'season', 'id' => $season->id]));

        $response->assertStatus(302);
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('seasons', ['id' => $season->id]);
    }

    public function test_force_delete_product_with_active_ticket_items_throws(): void
    {
        $product = Product::factory()->create();
        $ticket = Ticket::factory()->create();
        TicketItem::factory()->create(['product_id' => $product->id, 'ticket_id' => $ticket->id]);
        $product->delete();

        $response = $this->deleteJson(route('bo.register.trash.force-delete', ['type' => 'product', 'id' => $product->id]));

        $response->assertStatus(302);
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_force_delete_voucher_is_allowed(): void
    {
        $voucher = Voucher::factory()->create();
        $voucher->delete();

        $response = $this->deleteJson(route('bo.register.trash.force-delete', ['type' => 'voucher', 'id' => $voucher->id]));

        $response->assertRedirect();
        $this->assertDatabaseMissing('vouchers', ['id' => $voucher->id]);
    }

    public function test_force_delete_blocks_product_with_vouchers(): void
    {
        $product = Product::factory()->create();
        $member = Member::factory()->create();
        $product->delete();
        Voucher::factory()->create(['product_id' => $product->id, 'member_id' => $member->id]);

        $response = $this->deleteJson(route('bo.register.trash.force-delete', ['type' => 'product', 'id' => $product->id]));

        $response->assertStatus(302);
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_force_delete_blocks_voucher_with_ticket_items(): void
    {
        $voucher = Voucher::factory()->create();
        $voucher->delete();
        $ticket = Ticket::factory()->create();
        TicketItem::factory()->create(['voucher_id' => $voucher->id, 'ticket_id' => $ticket->id]);

        $response = $this->deleteJson(route('bo.register.trash.force-delete', ['type' => 'voucher', 'id' => $voucher->id]));

        $response->assertStatus(302);
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('vouchers', ['id' => $voucher->id]);
    }

    public function test_requires_restore_register_permission(): void
    {
        $user = User::factory()->create();
        $user->assignRole('cashier');
        $this->actingAs($user);

        $response = $this->get(route('bo.register.trash.index'));

        $response->assertForbidden();
    }

    public function test_requires_restore_register_permission_for_restore(): void
    {
        $user = User::factory()->create();
        $user->assignRole('cashier');
        $this->actingAs($user);

        $category = Category::factory()->create();
        $category->delete();

        $response = $this->postJson(route('bo.register.trash.restore', ['type' => 'category', 'id' => $category->id]));

        $response->assertForbidden();
    }

    public function test_requires_restore_register_permission_for_force_delete(): void
    {
        $user = User::factory()->create();
        $user->assignRole('cashier');
        $this->actingAs($user);

        $product = Product::factory()->create();
        $product->delete();

        $response = $this->deleteJson(route('bo.register.trash.force-delete', ['type' => 'product', 'id' => $product->id]));

        $response->assertForbidden();
    }
}
