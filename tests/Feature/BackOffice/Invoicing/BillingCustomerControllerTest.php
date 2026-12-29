<?php

namespace Tests\Feature\BackOffice\Invoicing;

use App\Domains\Invoicing\Enums\BillingCustomerType;
use App\Domains\Invoicing\Enums\InvoiceDeliveryMethod;
use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Models\Payment;
use App\Domains\MembershipFees\Models\MembershipFeeCampaignMember;
use App\Models\Member;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BillingCustomerControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_index_displays_billing_customers(): void
    {
        $this->actingAsAdmin();
        $member = Member::factory()->create();
        $billingCustomer = BillingCustomer::factory()->forMember($member)->create();

        $response = $this->get(route('bo.invoicing.billing-customers.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->component('backOffice/Invoicing/BillingCustomers/Index')
            ->has('billingCustomers.data', 1)
            ->where('billingCustomers.data.0.id', $billingCustomer->id)
            ->where('billingCustomers.data.0.member.id', $member->id)
        );
    }

    public function test_index_member_options_include_active_and_passive_members_only(): void
    {
        $this->actingAsAdmin();
        $active = Member::factory()->create(['first_name' => 'Active', 'last_name' => 'Alpha']);
        $passive = Member::factory()->passive()->create(['first_name' => 'Passive', 'last_name' => 'Beta']);
        $linked = Member::factory()->create(['first_name' => 'Linked', 'last_name' => 'Gamma']);
        BillingCustomer::factory()->forMember($linked)->create();
        Member::factory()->create([
            'first_name' => 'Anonymized',
            'last_name' => 'Delta',
            'anonymized_at' => now(),
        ]);

        $response = $this->get(route('bo.invoicing.billing-customers.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->has('members', 2)
            ->where('members.0.id', $active->id)
            ->where('members.1.id', $passive->id)
        );
    }

    public function test_index_can_search_organization_without_accents(): void
    {
        $this->actingAsAdmin();
        BillingCustomer::factory()->organization()->create(['organization_name' => 'Société de Tir']);
        BillingCustomer::factory()->organization()->create(['organization_name' => 'Armurerie du Lac']);

        $response = $this->get(route('bo.invoicing.billing-customers.index', ['search' => 'societe']));

        $response->assertInertia(fn (Assert $page) => $page
            ->has('billingCustomers.data', 1)
            ->where('billingCustomers.data.0.organization_name', 'Société de Tir')
        );
    }

    public function test_index_finds_a_customer_by_their_full_name(): void
    {
        $this->actingAsAdmin();
        $zoe = BillingCustomer::factory()->create(['first_name' => 'Zoé', 'last_name' => 'Martin']);
        BillingCustomer::factory()->create(['first_name' => 'Zoé', 'last_name' => 'Durand']);
        BillingCustomer::factory()->create(['first_name' => 'Bob', 'last_name' => 'Martin']);

        $response = $this->get(route('bo.invoicing.billing-customers.index', ['search' => 'zoe martin']));

        $response->assertInertia(fn (Assert $page) => $page
            ->has('billingCustomers.data', 1)
            ->where('billingCustomers.data.0.id', $zoe->id)
        );
    }

    public function test_index_is_sorted_by_displayed_name(): void
    {
        $this->actingAsAdmin();
        $zoe = BillingCustomer::factory()->create(['first_name' => 'Zoé', 'last_name' => 'Abt']);
        $club = BillingCustomer::factory()->organization()->create(['organization_name' => 'Club de tir']);
        $alice = BillingCustomer::factory()->create(['first_name' => 'Alice', 'last_name' => 'Zurcher']);

        $response = $this->get(route('bo.invoicing.billing-customers.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('billingCustomers.data.0.id', $alice->id)
            ->where('billingCustomers.data.1.id', $club->id)
            ->where('billingCustomers.data.2.id', $zoe->id)
        );
    }

    public function test_create_page_is_rendered(): void
    {
        $this->actingAsAdmin();

        $response = $this->get(route('bo.invoicing.billing-customers.create'));

        $response->assertInertia(fn (Assert $page) => $page
            ->component('backOffice/Invoicing/BillingCustomers/Create')
            ->has('types', 2)
            ->has('deliveryMethods', 2)
        );
    }

    public function test_edit_page_is_rendered(): void
    {
        $this->actingAsAdmin();
        $billingCustomer = BillingCustomer::factory()->create();

        $response = $this->get(route('bo.invoicing.billing-customers.edit', $billingCustomer));

        $response->assertInertia(fn (Assert $page) => $page
            ->component('backOffice/Invoicing/BillingCustomers/Edit')
            ->where('billingCustomer.id', $billingCustomer->id)
        );
    }

    public function test_creates_an_individual_billing_customer(): void
    {
        $this->actingAsAdmin();

        $response = $this->post(route('bo.invoicing.billing-customers.store'), [
            'type' => 'individual',
            'first_name' => 'Alice',
            'last_name' => 'Martin',
            'organization_name' => '',
            'address' => 'Rue du Lac 4',
            'postal_code' => '1003',
            'city' => 'Lausanne',
            'country' => 'CH',
            'email' => 'alice@example.test',
            'phone' => '+41 21 000 00 00',
            'preferred_invoice_delivery' => 'email',
        ]);

        $billingCustomer = BillingCustomer::first();

        $response->assertRedirect(route('bo.invoicing.billing-customers.edit', $billingCustomer));
        $response->assertSessionHas('success');
        $this->assertSame(BillingCustomerType::Individual, $billingCustomer->type);
        $this->assertSame('Alice', $billingCustomer->first_name);
        $this->assertSame(InvoiceDeliveryMethod::Email, $billingCustomer->preferred_invoice_delivery);
        $this->assertNull($billingCustomer->member_id);
    }

    public function test_creates_an_organization_billing_customer(): void
    {
        $this->actingAsAdmin();

        $response = $this->post(route('bo.invoicing.billing-customers.store'), [
            'type' => 'organization',
            'first_name' => '',
            'last_name' => '',
            'organization_name' => 'Tir Sportif SA',
            'address' => 'Route de la Plaine 1',
            'postal_code' => '1174',
            'city' => 'Pampigny',
            'country' => 'CH',
            'email' => '',
            'phone' => '',
            'preferred_invoice_delivery' => 'postal',
        ]);

        $billingCustomer = BillingCustomer::first();

        $response->assertRedirect(route('bo.invoicing.billing-customers.edit', $billingCustomer));
        $this->assertSame(BillingCustomerType::Organization, $billingCustomer->type);
        $this->assertSame('Tir Sportif SA', $billingCustomer->organization_name);
    }

    public function test_rejects_email_delivery_without_email(): void
    {
        $this->actingAsAdmin();

        $response = $this->post(route('bo.invoicing.billing-customers.store'), [
            'type' => 'individual',
            'first_name' => 'Alice',
            'last_name' => 'Martin',
            'address' => 'Rue du Lac 4',
            'postal_code' => '1003',
            'city' => 'Lausanne',
            'country' => 'CH',
            'email' => '',
            'preferred_invoice_delivery' => 'email',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertDatabaseCount('billing_customers', 0);
    }

    public function test_allows_postal_delivery_without_email(): void
    {
        $this->actingAsAdmin();

        $response = $this->post(route('bo.invoicing.billing-customers.store'), [
            'type' => 'individual',
            'first_name' => 'Alice',
            'last_name' => 'Martin',
            'address' => 'Rue du Lac 4',
            'postal_code' => '1003',
            'city' => 'Lausanne',
            'country' => 'CH',
            'email' => '',
            'preferred_invoice_delivery' => 'postal',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseCount('billing_customers', 1);
    }

    public function test_rejects_an_individual_without_names(): void
    {
        $this->actingAsAdmin();

        $response = $this->post(route('bo.invoicing.billing-customers.store'), [
            'type' => 'individual',
            'first_name' => '',
            'last_name' => '',
            'address' => 'Rue du Lac 4',
            'postal_code' => '1003',
            'city' => 'Lausanne',
            'country' => 'CH',
            'preferred_invoice_delivery' => 'email',
        ]);

        $response->assertSessionHasErrors(['first_name', 'last_name']);
        $this->assertDatabaseCount('billing_customers', 0);
    }

    public function test_rejects_an_organization_without_name(): void
    {
        $this->actingAsAdmin();

        $response = $this->post(route('bo.invoicing.billing-customers.store'), [
            'type' => 'organization',
            'organization_name' => '',
            'address' => 'Route de la Plaine 1',
            'postal_code' => '1174',
            'city' => 'Pampigny',
            'country' => 'CH',
            'preferred_invoice_delivery' => 'postal',
        ]);

        $response->assertSessionHasErrors('organization_name');
        $this->assertDatabaseCount('billing_customers', 0);
    }

    public function test_rejects_an_invalid_country_code(): void
    {
        $this->actingAsAdmin();

        $response = $this->post(route('bo.invoicing.billing-customers.store'), [
            'type' => 'individual',
            'first_name' => 'Alice',
            'last_name' => 'Martin',
            'address' => 'Rue du Lac 4',
            'postal_code' => '1003',
            'city' => 'Lausanne',
            'country' => 'Suisse',
            'preferred_invoice_delivery' => 'email',
        ]);

        $response->assertSessionHasErrors('country');
    }

    public function test_rejects_an_address_that_does_not_fit_the_qr_bill(): void
    {
        $this->actingAsAdmin();

        $response = $this->post(route('bo.invoicing.billing-customers.store'), [
            'type' => 'individual',
            'first_name' => str_repeat('a', 35),
            'last_name' => str_repeat('b', 35),
            'address' => str_repeat('c', 71),
            'postal_code' => str_repeat('1', 17),
            'city' => str_repeat('d', 36),
            'country' => 'ZZ',
            'preferred_invoice_delivery' => 'postal',
        ]);

        $response->assertSessionHasErrors([
            'last_name' => 'Le prénom et le nom ne peuvent pas dépasser 70 caractères au total.',
            'address' => "L'adresse ne peut pas dépasser 70 caractères.",
            'postal_code' => 'Le code postal ne peut pas dépasser 16 caractères.',
            'city' => 'La ville ne peut pas dépasser 35 caractères.',
            'country' => "Ce code pays n'existe pas.",
        ]);
        $this->assertDatabaseCount('billing_customers', 0);
    }

    public function test_stores_the_country_code_in_upper_case(): void
    {
        $this->actingAsAdmin();

        $this->post(route('bo.invoicing.billing-customers.store'), [
            'type' => 'organization',
            'organization_name' => 'Société de tir',
            'address' => 'Rue du Lac 4',
            'postal_code' => '74000',
            'city' => 'Annecy',
            'country' => 'fr',
            'preferred_invoice_delivery' => 'postal',
        ])->assertSessionHasNoErrors();

        $this->assertSame('FR', BillingCustomer::sole()->country);
    }

    public function test_updates_a_billing_customer(): void
    {
        $this->actingAsAdmin();
        $billingCustomer = BillingCustomer::factory()->create();

        $response = $this->put(route('bo.invoicing.billing-customers.update', $billingCustomer), [
            'type' => 'individual',
            'first_name' => 'Alice',
            'last_name' => 'Martin',
            'organization_name' => '',
            'address' => 'Rue du Lac 4',
            'postal_code' => '1003',
            'city' => 'Lausanne',
            'country' => 'CH',
            'email' => 'alice@example.test',
            'phone' => '',
            'preferred_invoice_delivery' => 'postal',
        ]);

        $response->assertRedirect(route('bo.invoicing.billing-customers.edit', $billingCustomer));
        $billingCustomer->refresh();
        $this->assertSame('Alice', $billingCustomer->first_name);
        $this->assertSame('Lausanne', $billingCustomer->city);
        $this->assertSame(InvoiceDeliveryMethod::Postal, $billingCustomer->preferred_invoice_delivery);
    }

    public function test_persists_automatic_sync_toggle_and_stops_member_sync(): void
    {
        $this->actingAsAdmin();
        $member = Member::factory()->create(['city' => 'Lausanne']);
        $billingCustomer = BillingCustomer::factory()->forMember($member)->create(['city' => 'Lausanne']);

        $this->put(route('bo.invoicing.billing-customers.update', $billingCustomer), [
            'type' => 'individual',
            'first_name' => 'Alice',
            'last_name' => 'Martin',
            'organization_name' => '',
            'address' => 'Rue du Lac 4',
            'postal_code' => '1003',
            'city' => 'Morges',
            'country' => 'CH',
            'email' => 'alice@example.test',
            'phone' => '',
            'preferred_invoice_delivery' => 'email',
            'sync_with_member' => false,
        ])->assertSessionHasNoErrors();

        $billingCustomer->refresh();
        $this->assertFalse($billingCustomer->sync_with_member);
        $this->assertSame('Morges', $billingCustomer->city);

        $member->update(['city' => 'Neuchâtel']);

        $this->assertSame('Morges', $billingCustomer->fresh()->city);
    }

    public function test_updates_the_customer_of_an_archived_member(): void
    {
        $this->actingAsAdmin();
        $member = Member::factory()->create(['city' => 'Lausanne']);
        $billingCustomer = BillingCustomer::factory()->forMember($member)->create(['city' => 'Lausanne']);
        $member->delete();

        $response = $this->put(
            route('bo.invoicing.billing-customers.update', $billingCustomer),
            $this->customerData(['city' => 'Morges', 'sync_with_member' => true]),
        );

        $response->assertRedirect(route('bo.invoicing.billing-customers.edit', $billingCustomer));
        $response->assertSessionHasNoErrors();
        $this->assertSame('Morges', $billingCustomer->fresh()->city);
    }

    public function test_a_closed_customer_never_syncs_again(): void
    {
        $this->actingAsAdmin();
        $member = Member::factory()->create(['city' => 'Lausanne']);
        $billingCustomer = BillingCustomer::factory()->forMember($member)->create();
        $billingCustomer->close();

        $this->put(
            route('bo.invoicing.billing-customers.update', $billingCustomer),
            $this->customerData(['city' => 'Morges', 'sync_with_member' => true]),
        )->assertSessionHasNoErrors();

        $billingCustomer->refresh();
        $this->assertFalse($billingCustomer->sync_with_member);
        $this->assertSame('Morges', $billingCustomer->city);
    }

    public function test_creates_billing_customer_from_member(): void
    {
        $this->actingAsAdmin();
        $member = Member::factory()->create([
            'first_name' => 'Alice',
            'last_name' => 'Martin',
            'city' => 'Lausanne',
        ]);

        $response = $this->post(route('bo.invoicing.billing-customers.sync-member'), [
            'member_id' => $member->id,
        ]);

        $billingCustomer = BillingCustomer::first();

        $response->assertRedirect(route('bo.invoicing.billing-customers.edit', $billingCustomer));
        $this->assertSame($member->id, $billingCustomer->member_id);
        $this->assertSame('Lausanne', $billingCustomer->city);
    }

    public function test_rejects_second_billing_customer_for_same_member(): void
    {
        $this->actingAsAdmin();
        $member = Member::factory()->create();
        BillingCustomer::factory()->forMember($member)->create();

        $response = $this->post(route('bo.invoicing.billing-customers.sync-member'), [
            'member_id' => $member->id,
        ]);

        $response->assertSessionHasErrors('member_id');
        $this->assertDatabaseCount('billing_customers', 1);
    }

    public function test_synchronizes_existing_member_billing_customer(): void
    {
        $this->actingAsAdmin();
        $member = Member::factory()->create(['city' => 'Lausanne']);
        $billingCustomer = BillingCustomer::factory()->forMember($member)->create(['city' => 'Lausanne']);
        $member->update(['city' => 'Morges']);

        $response = $this->post(route('bo.invoicing.billing-customers.sync', $billingCustomer));

        $response->assertRedirect(route('bo.invoicing.billing-customers.edit', $billingCustomer));
        $response->assertSessionHas('success');
        $this->assertSame('Morges', $billingCustomer->fresh()->city);
    }

    public function test_deletes_a_billing_customer_without_invoices(): void
    {
        $this->actingAsAdmin();
        $billingCustomer = BillingCustomer::factory()->create();

        $response = $this->delete(route('bo.invoicing.billing-customers.destroy', $billingCustomer));

        $response->assertRedirect(route('bo.invoicing.billing-customers.index'));
        $this->assertModelMissing($billingCustomer);
    }

    public function test_deleting_from_the_list_keeps_the_page_and_filters(): void
    {
        $this->actingAsAdmin();
        $billingCustomer = BillingCustomer::factory()->create();
        $listUrl = route('bo.invoicing.billing-customers.index', ['page' => 2, 'search' => 'mar']);

        $this->from($listUrl)
            ->delete(route('bo.invoicing.billing-customers.destroy', $billingCustomer))
            ->assertRedirect($listUrl);
    }

    public function test_does_not_delete_a_billing_customer_with_invoices(): void
    {
        $this->actingAsAdmin();
        $billingCustomer = BillingCustomer::factory()->create();
        Invoice::factory()->create(['billing_customer_id' => $billingCustomer->id]);

        $response = $this->delete(route('bo.invoicing.billing-customers.destroy', $billingCustomer));

        $response->assertSessionHasErrors('action');
        $this->assertModelExists($billingCustomer);
    }

    public function test_does_not_delete_a_billing_customer_of_a_membership_fee_campaign(): void
    {
        $this->actingAsAdmin();
        $campaignMember = MembershipFeeCampaignMember::factory()->create();

        $response = $this->delete(route('bo.invoicing.billing-customers.destroy', $campaignMember->billingCustomer));

        $response->assertSessionHasErrors('action');
        $this->assertModelExists($campaignMember->billingCustomer);
    }

    public function test_does_not_delete_a_billing_customer_with_payments(): void
    {
        $this->actingAsAdmin();
        $billingCustomer = BillingCustomer::factory()->create();
        Payment::factory()->for($billingCustomer)->create();

        $response = $this->delete(route('bo.invoicing.billing-customers.destroy', $billingCustomer));

        $response->assertSessionHasErrors('action');
        $this->assertModelExists($billingCustomer);
    }

    public function test_user_without_invoicing_permission_cannot_access_billing_customers(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('access backoffice');
        $this->actingAs($user);

        $this->get(route('bo.invoicing.billing-customers.index'))->assertForbidden();
        $this->post(route('bo.invoicing.billing-customers.store'), [])->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('bo.invoicing.billing-customers.index'))->assertRedirect('/login');
    }

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        return $admin;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function customerData(array $overrides = []): array
    {
        return [
            'type' => 'individual',
            'first_name' => 'Alice',
            'last_name' => 'Martin',
            'organization_name' => '',
            'address' => 'Rue du Lac 4',
            'postal_code' => '1003',
            'city' => 'Lausanne',
            'country' => 'CH',
            'email' => 'alice@example.test',
            'phone' => '',
            'preferred_invoice_delivery' => 'email',
            ...$overrides,
        ];
    }
}
