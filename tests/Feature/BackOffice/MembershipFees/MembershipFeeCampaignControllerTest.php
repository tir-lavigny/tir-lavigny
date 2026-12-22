<?php

namespace Tests\Feature\BackOffice\MembershipFees;

use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\Invoicing\Events\InvoiceIssued;
use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\MembershipFees\Enums\CampaignMemberStatus;
use App\Domains\MembershipFees\Enums\MembershipFeeCampaignStatus;
use App\Domains\MembershipFees\Jobs\IssueCampaignInvoicesJob;
use App\Domains\MembershipFees\Models\MembershipFeeCampaign;
use App\Domains\MembershipFees\Models\MembershipFeeCampaignMember;
use App\Domains\MembershipFees\Models\MembershipFeeType as MembershipFeeTypeModel;
use App\MemberStatus;
use App\Models\Member;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\Support\TravelsToInvoicingYear;
use Tests\TestCase;

class MembershipFeeCampaignControllerTest extends TestCase
{
    use RefreshDatabase;
    use TravelsToInvoicingYear;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_index_lists_fee_types_and_campaigns(): void
    {
        $this->actingAsAdmin();
        $feeType = MembershipFeeTypeModel::factory()->create(['name' => 'Cotisation active']);
        $campaign = MembershipFeeCampaign::factory()->create(['name' => 'Cotisations 2027', 'year' => 2027]);

        $this->get(route('bo.invoicing.membership-fee-types.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('backOffice/Invoicing/MembershipFeeTypes/Index')
                ->where('feeTypes.data.0.id', $feeType->id)
            );

        $this->get(route('bo.invoicing.membership-fee-campaigns.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('backOffice/Invoicing/MembershipFeeCampaigns/Index')
                ->where('campaigns.data.0.id', $campaign->id)
            );
    }

    public function test_creates_a_membership_fee_type(): void
    {
        $this->actingAsAdmin();

        $response = $this->post(route('bo.invoicing.membership-fee-types.store'), [
            'name' => 'Cotisation active',
            'member_status' => MemberStatus::ACTIVE->value,
            'is_active' => true,
            'description' => 'Cotisation annuelle',
            'amount' => '150.00',
        ]);

        $feeType = MembershipFeeTypeModel::sole();

        $response->assertRedirect(route('bo.invoicing.membership-fee-types.index'));
        $this->assertSame(15000, $feeType->amount_cents);
        $this->assertSame(MemberStatus::ACTIVE, $feeType->member_status);
        $this->assertTrue($feeType->is_active);
    }

    public function test_rejects_a_second_active_fee_type_for_the_same_member_status(): void
    {
        $this->actingAsAdmin();
        MembershipFeeTypeModel::factory()->create(['member_status' => MemberStatus::ACTIVE]);

        $response = $this->post(route('bo.invoicing.membership-fee-types.store'), [
            'name' => 'Autre cotisation active',
            'member_status' => MemberStatus::ACTIVE->value,
            'is_active' => true,
            'amount' => '120.00',
        ]);

        $response->assertSessionHasErrors('member_status');
        $this->assertDatabaseCount('membership_fee_types', 1);
    }

    public function test_a_fee_type_can_replace_a_deactivated_one(): void
    {
        $this->actingAsAdmin();
        $retired = MembershipFeeTypeModel::factory()->create(['name' => 'Tarif 2026', 'amount_cents' => 12000]);

        $this->put(route('bo.invoicing.membership-fee-types.update', $retired), [
            'name' => 'Tarif 2026',
            'member_status' => MemberStatus::ACTIVE->value,
            'is_active' => false,
            'amount' => '120.00',
        ])->assertSessionHasNoErrors();
        $this->post(route('bo.invoicing.membership-fee-types.store'), [
            'name' => 'Tarif 2027',
            'member_status' => MemberStatus::ACTIVE->value,
            'is_active' => true,
            'amount' => '150.00',
        ])->assertSessionHasNoErrors();

        $this->assertFalse($retired->fresh()->is_active);
        $this->assertSame('Tarif 2027', MembershipFeeTypeModel::query()->active()->sole()->name);
    }

    public function test_a_deactivated_fee_type_cannot_be_reactivated_beside_its_replacement(): void
    {
        $this->actingAsAdmin();
        $retired = MembershipFeeTypeModel::factory()->inactive()->create(['name' => 'Tarif 2026']);
        MembershipFeeTypeModel::factory()->create();

        $this->put(route('bo.invoicing.membership-fee-types.update', $retired), [
            'name' => 'Tarif 2026',
            'member_status' => MemberStatus::ACTIVE->value,
            'is_active' => true,
            'amount' => '120.00',
        ])->assertSessionHasErrors('member_status');

        $this->assertFalse($retired->fresh()->is_active);
    }

    public function test_rejects_a_duplicate_campaign_year(): void
    {
        $this->actingAsAdmin();
        MembershipFeeCampaign::factory()->create(['year' => 2027]);

        $response = $this->post(route('bo.invoicing.membership-fee-campaigns.store'), [
            'year' => 2027,
            'name' => 'Deuxième campagne',
            'issue_date' => '2027-01-01',
            'due_date' => '2027-02-01',
        ]);

        $response->assertSessionHasErrors('year');
        $this->assertDatabaseCount('membership_fee_campaigns', 1);
    }

    public function test_preview_creates_members_once_and_preserves_adjustments(): void
    {
        $this->actingAsAdmin();
        $this->configureFeeTypes();
        $campaign = $this->campaign();
        $active = $this->member('Alice', 'Martin');
        $passive = Member::factory()->passive()->create(['first_name' => 'Bob', 'last_name' => 'Durand']);

        $this->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign))
            ->assertRedirect();

        $this->assertDatabaseCount('membership_fee_campaign_members', 2);
        $this->assertDatabaseCount('billing_customers', 2);
        $this->assertSame(MembershipFeeCampaignStatus::Preview, $campaign->fresh()->status);

        $campaignMember = MembershipFeeCampaignMember::where('member_id', $active->id)->sole();
        $campaignMember->update([
            'discount_amount_cents' => 2500,
            'discount_reason' => 'Performance',
            'final_amount_cents' => 12500,
            'status' => CampaignMemberStatus::Excluded,
        ]);

        $this->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign))
            ->assertRedirect();

        $this->assertDatabaseCount('membership_fee_campaign_members', 2);
        $this->assertSame(2500, $campaignMember->fresh()->discount_amount_cents);
        $this->assertSame(CampaignMemberStatus::Excluded, $campaignMember->fresh()->status);
    }

    public function test_preview_fails_when_a_member_status_has_no_fee_type(): void
    {
        $this->actingAsAdmin();
        MembershipFeeTypeModel::factory()->create(['member_status' => MemberStatus::ACTIVE]);
        Member::factory()->passive()->create();
        $campaign = $this->campaign();

        $response = $this->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign));

        $response->assertSessionHasErrors('action');
        $this->assertDatabaseCount('membership_fee_campaign_members', 0);
    }

    public function test_campaign_member_search_is_live_compatible_and_accent_insensitive(): void
    {
        $this->actingAsAdmin();
        $this->configureFeeTypes();
        $campaign = $this->campaign();
        $elodie = Member::factory()->create([
            'first_name' => 'Élodie',
            'last_name' => 'Rochat',
            'email' => 'elodie@example.test',
        ]);
        $this->member('Bob', 'Durand');
        $this->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign));

        $this->get(route('bo.invoicing.membership-fee-campaigns.show', [
            'membershipFeeCampaign' => $campaign,
            'search' => 'elodie',
        ]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('members.data.0.member_id', $elodie->id)
                ->where('members.data.0.member.name', 'Élodie Rochat')
                ->has('members.data', 1)
            );
    }

    public function test_campaign_members_are_found_by_full_name(): void
    {
        $this->actingAsAdmin();
        $campaign = $this->campaign();
        $zoe = $this->member('Zoé', 'Martin');
        MembershipFeeCampaignMember::factory()->for($campaign, 'campaign')->for($zoe)->create();
        MembershipFeeCampaignMember::factory()->for($campaign, 'campaign')->for($this->member('Bob', 'Martin'))->create();

        $this->get(route('bo.invoicing.membership-fee-campaigns.show', [$campaign, 'search' => 'zoe martin']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('members.data', 1)
                ->where('members.data.0.member_id', $zoe->id)
            );
    }

    public function test_campaign_members_are_sorted_by_displayed_name_in_the_list_and_the_export(): void
    {
        $this->actingAsAdmin();
        $campaign = $this->campaign();
        MembershipFeeCampaignMember::factory()->for($campaign, 'campaign')->for($this->member('Zoé', 'Abt'))->create();
        MembershipFeeCampaignMember::factory()->for($campaign, 'campaign')->for($this->member('Élodie', 'Rochat'))->create();
        MembershipFeeCampaignMember::factory()->for($campaign, 'campaign')->for($this->member('Bob', 'Zurcher'))->create();

        $this->get(route('bo.invoicing.membership-fee-campaigns.show', $campaign))
            ->assertInertia(fn (Assert $page) => $page
                ->where('members.data.0.member.name', 'Bob Zurcher')
                ->where('members.data.1.member.name', 'Élodie Rochat')
                ->where('members.data.2.member.name', 'Zoé Abt')
            );

        $export = $this->get(route('bo.invoicing.membership-fee-campaigns.export', [$campaign, 'format' => 'csv']))->streamedContent();
        $this->assertMatchesRegularExpression('/Bob Zurcher.*Élodie Rochat.*Zoé Abt/s', $export);
    }

    public function test_requires_a_reason_for_full_exemption_and_updates_discount(): void
    {
        $this->actingAsAdmin();
        $this->configureFeeTypes();
        $campaign = $this->campaign();
        $this->member('Alice', 'Martin');
        $this->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign));

        $campaignMember = MembershipFeeCampaignMember::sole();

        $response = $this->put(route('bo.invoicing.membership-fee-campaigns.members.discount', [$campaign, $campaignMember]), [
            'discount' => '150.00',
            'reason' => '',
        ]);

        $response->assertSessionHasErrors('reason');
        $this->assertSame(0, $campaignMember->fresh()->discount_amount_cents);

        $this->put(route('bo.invoicing.membership-fee-campaigns.members.discount', [$campaign, $campaignMember]), [
            'discount' => '30.00',
            'reason' => 'Performance',
        ])->assertRedirect();

        $campaignMember->refresh();
        $this->assertSame(3000, $campaignMember->discount_amount_cents);
        $this->assertSame(12000, $campaignMember->final_amount_cents);
        $this->assertSame(CampaignMemberStatus::Pending, $campaignMember->status);
    }

    public function test_recalculates_base_amounts_from_current_fee_types_and_resets_validation(): void
    {
        $this->actingAsAdmin();
        $this->configureFeeTypes();
        $campaign = $this->campaign();
        $this->member('Alice', 'Martin');
        $this->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign));
        $campaignMember = MembershipFeeCampaignMember::sole();
        $this->post(route('bo.invoicing.membership-fee-campaigns.validate', $campaign));

        $feeType = MembershipFeeTypeModel::query()
            ->where('member_status', MemberStatus::ACTIVE)
            ->firstOrFail();
        $feeType->update([
            'name' => 'Cotisation active révisée',
            'amount_cents' => 20000,
        ]);

        $this->post(route('bo.invoicing.membership-fee-campaigns.refresh-base-amounts', $campaign))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $campaignMember->refresh();
        $campaign->refresh();

        $this->assertSame(20000, $campaignMember->base_amount_cents);
        $this->assertSame(20000, $campaignMember->final_amount_cents);
        $this->assertSame('Cotisation active révisée', $campaignMember->fee_type_name);
        $this->assertSame(CampaignMemberStatus::Pending, $campaignMember->status);
        $this->assertNull($campaignMember->validated_at);
        $this->assertSame(MembershipFeeCampaignStatus::Preview, $campaign->status);
        $this->assertDatabaseHas('membership_fee_campaign_activity_logs', [
            'membership_fee_campaign_id' => $campaign->id,
            'action' => 'campaign.base_amounts_refreshed',
        ]);
    }

    public function test_recalculation_preserves_full_exemption_semantics(): void
    {
        $this->actingAsAdmin();
        $this->configureFeeTypes();
        $campaign = $this->campaign();
        $this->member('Alice', 'Martin');
        $this->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign));
        $campaignMember = MembershipFeeCampaignMember::sole();

        $this->put(route('bo.invoicing.membership-fee-campaigns.members.discount', [$campaign, $campaignMember]), [
            'discount' => '150.00',
            'reason' => 'Décision du comité',
        ]);

        $feeType = MembershipFeeTypeModel::query()
            ->where('member_status', MemberStatus::ACTIVE)
            ->firstOrFail();
        $feeType->update(['amount_cents' => 20000]);

        $this->post(route('bo.invoicing.membership-fee-campaigns.refresh-base-amounts', $campaign))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $campaignMember->refresh();

        $this->assertSame(20000, $campaignMember->base_amount_cents);
        $this->assertSame(20000, $campaignMember->discount_amount_cents);
        $this->assertSame(0, $campaignMember->final_amount_cents);
        $this->assertSame('Décision du comité', $campaignMember->discount_reason);
        $this->assertTrue($campaignMember->is_full_exemption);
    }

    public function test_recalculation_is_blocked_when_a_discount_exceeds_the_new_base(): void
    {
        $this->actingAsAdmin();
        $this->configureFeeTypes();
        $campaign = $this->campaign();
        $this->member('Alice', 'Martin');
        $this->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign));
        $campaignMember = MembershipFeeCampaignMember::sole();

        $this->put(route('bo.invoicing.membership-fee-campaigns.members.discount', [$campaign, $campaignMember]), [
            'discount' => '100.00',
            'reason' => 'Remise importante',
        ]);

        $feeType = MembershipFeeTypeModel::query()
            ->where('member_status', MemberStatus::ACTIVE)
            ->firstOrFail();
        $feeType->update(['amount_cents' => 5000]);

        $this->post(route('bo.invoicing.membership-fee-campaigns.refresh-base-amounts', $campaign))
            ->assertRedirect()
            ->assertSessionHasErrors('action');

        $campaignMember->refresh();
        $this->assertSame(15000, $campaignMember->base_amount_cents);
        $this->assertSame(10000, $campaignMember->discount_amount_cents);
    }

    public function test_recalculation_ignores_a_deleted_member(): void
    {
        $this->actingAsAdmin();
        $this->configureFeeTypes();
        $campaign = $this->campaign();
        $alice = $this->member('Alice', 'Martin');
        $bob = $this->member('Bob', 'Durand');
        $this->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign));
        $bob->delete();
        MembershipFeeTypeModel::where('member_status', MemberStatus::ACTIVE)->update(['amount_cents' => 18000]);

        $this->post(route('bo.invoicing.membership-fee-campaigns.refresh-base-amounts', $campaign))
            ->assertSessionHas('success', '1 montant(s) de base recalculé(s). 1 membre(s) supprimé(s) ignoré(s).');

        $this->assertSame(18000, $campaign->members()->where('member_id', $alice->id)->sole()->base_amount_cents);
        $this->assertSame(15000, $campaign->members()->where('member_id', $bob->id)->sole()->base_amount_cents);
    }

    public function test_excludes_and_reintegrates_a_member(): void
    {
        $this->actingAsAdmin();
        $this->configureFeeTypes();
        $campaign = $this->campaign();
        $this->member('Alice', 'Martin');
        $this->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign));
        $campaignMember = MembershipFeeCampaignMember::sole();

        $this->post(route('bo.invoicing.membership-fee-campaigns.members.exclude', [$campaign, $campaignMember]))
            ->assertRedirect();

        $this->assertSame(CampaignMemberStatus::Excluded, $campaignMember->fresh()->status);

        $this->post(route('bo.invoicing.membership-fee-campaigns.members.include', [$campaign, $campaignMember]))
            ->assertRedirect();

        $this->assertSame(CampaignMemberStatus::Pending, $campaignMember->fresh()->status);
    }

    public function test_validates_campaign_generates_and_issues_invoices(): void
    {
        $this->actingAsAdmin();
        $this->configureFeeTypes();
        $campaign = $this->campaign();
        $this->member('Alice', 'Martin');
        $this->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign));

        $campaignMember = MembershipFeeCampaignMember::sole();
        $this->put(route('bo.invoicing.membership-fee-campaigns.members.discount', [$campaign, $campaignMember]), [
            'discount' => '30.00',
            'reason' => 'Performance',
        ]);

        $this->post(route('bo.invoicing.membership-fee-campaigns.validate', $campaign))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(MembershipFeeCampaignStatus::Validated, $campaign->fresh()->status);

        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.generate', $campaign))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $invoice = Invoice::sole();
        $campaign->refresh();

        $this->assertSame(MembershipFeeCampaignStatus::Invoiced, $campaign->status);
        $this->assertTrue($campaign->is($invoice->source));
        $this->assertSame(12000, $invoice->total_cents);
        $this->assertCount(2, $invoice->items);
        $this->assertSame(InvoiceStatus::Draft, $invoice->status);

        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.issue', $campaign))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Issued, $invoice->status);
        $this->assertSame('2027-0001', $invoice->invoice_number);
        $this->assertSame(MembershipFeeCampaignStatus::Issued, $campaign->fresh()->status);
        $this->assertDatabaseHas('membership_fee_campaign_activity_logs', [
            'membership_fee_campaign_id' => $campaign->id,
            'action' => 'campaign.invoices_issued',
        ]);
    }

    public function test_full_exemption_invoice_becomes_paid_after_issue(): void
    {
        $this->actingAsAdmin();
        $this->configureFeeTypes();
        $campaign = $this->campaign();
        $this->member('Alice', 'Martin');
        $this->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign));
        $campaignMember = MembershipFeeCampaignMember::sole();

        $this->put(route('bo.invoicing.membership-fee-campaigns.members.discount', [$campaign, $campaignMember]), [
            'discount' => '150.00',
            'reason' => 'Décision du comité',
        ]);
        $this->post(route('bo.invoicing.membership-fee-campaigns.validate', $campaign));
        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.generate', $campaign));
        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.issue', $campaign));

        $invoice = Invoice::sole();

        $this->assertSame(0, $invoice->total_cents);
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame(2, $invoice->items()->count());
        $this->assertTrue($invoice->items()->where('type', 'discount')->exists());
    }

    public function test_partial_validation_is_reported_as_a_single_warning_with_the_first_reason(): void
    {
        $this->actingAsAdmin();
        $this->configureFeeTypes();
        $campaign = $this->campaign();
        $alice = $this->member('Alice', 'Martin');
        $this->member('Bob', 'Durand');
        $this->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign));
        BillingCustomer::query()->where('member_id', $alice->id)->update(['city' => '']);

        $this->post(route('bo.invoicing.membership-fee-campaigns.validate', $campaign))
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('warning', fn (string $message): bool => str_starts_with($message, '1 membre(s) validé(s). 1 membre(s) en erreur : ')
                && str_contains($message, 'La localité de facturation est manquante.'));
    }

    public function test_batch_issue_reports_failures_and_keeps_the_campaign_invoiced(): void
    {
        $this->actingAsAdmin();
        $this->configureFeeTypes();
        $campaign = $this->campaign();
        $alice = $this->member('Alice', 'Martin');
        $this->member('Bob', 'Durand');
        $this->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign));
        $this->post(route('bo.invoicing.membership-fee-campaigns.validate', $campaign));
        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.generate', $campaign));

        BillingCustomer::query()->where('member_id', $alice->id)->update(['email' => null]);
        Log::spy();

        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.issue', $campaign))
            ->assertRedirect()
            ->assertSessionHas('success');

        $failed = Invoice::where('status', InvoiceStatus::Draft)->firstOrFail();
        $this->get(route('bo.invoicing.membership-fee-campaigns.show', $campaign))
            ->assertInertia(fn (Assert $page) => $page
                ->where('isIssuing', false)
                ->where('activityLogs.0.action', 'campaign.invoices_issued')
                ->where('activityLogs.0.metadata.issued', 1)
                ->where('activityLogs.0.metadata.errors', [
                    "Alice Martin : La facture #{$failed->id} ne peut pas être émise : le client n’a pas d’adresse email pour l’envoi par email.",
                ])
            );
        Log::shouldHaveReceived('warning')->withArgs(
            fn (string $message, array $context): bool => $message === 'Campaign invoice issuance skipped'
                && $context['campaign_id'] === $campaign->id
                && $context['invoice_id'] === $failed->id,
        );
        $this->assertSame(1, Invoice::where('status', InvoiceStatus::Issued)->count());
        $this->assertSame(1, Invoice::where('status', InvoiceStatus::Draft)->count());
        $this->assertSame(MembershipFeeCampaignStatus::Invoiced, $campaign->fresh()->status);
    }

    public function test_issuing_is_queued_and_locks_the_campaign_until_it_is_done(): void
    {
        Queue::fake();
        $this->actingAsAdmin();
        $campaign = $this->invoicedCampaign('Alice', 'Bob');

        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.issue', $campaign))
            ->assertSessionHas('success', 'Émission de 2 facture(s) lancée. Elle démarre dans la minute.');

        Queue::assertPushed(IssueCampaignInvoicesJob::class, 1);
        $this->assertSame(2, Invoice::where('status', InvoiceStatus::Draft)->count());
        $this->get(route('bo.invoicing.membership-fee-campaigns.show', $campaign))
            ->assertInertia(fn (Assert $page) => $page
                ->where('isIssuing', true)
                ->where('canIssueInvoices', false)
                ->where('canReopenCampaign', false)
                ->where('canDeleteCampaign', false)
            );
        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.issue', $campaign))->assertForbidden();

        $this->travel(MembershipFeeCampaign::ISSUING_TIMEOUT_MINUTES)->minutes();

        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.issue', $campaign))->assertSessionHas('success');
    }

    public function test_issuing_continues_in_a_new_job_when_the_time_slice_is_used_up(): void
    {
        Queue::fake();
        $this->actingAsAdmin();
        $campaign = $this->invoicedCampaign('Alice', 'Bob');
        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.issue', $campaign));
        Event::listen(InvoiceIssued::class, fn () => $this->travel(IssueCampaignInvoicesJob::SLICE_SECONDS)->seconds());

        $this->app->call([Queue::pushed(IssueCampaignInvoicesJob::class)->last(), 'handle']);

        $this->assertSame(1, Invoice::where('status', InvoiceStatus::Issued)->count());
        $this->assertTrue($campaign->fresh()->isIssuing());
        Queue::assertPushed(IssueCampaignInvoicesJob::class, 2);

        $this->app->call([Queue::pushed(IssueCampaignInvoicesJob::class)->last(), 'handle']);

        $this->assertSame(2, Invoice::where('status', InvoiceStatus::Issued)->count());
        $this->assertFalse($campaign->fresh()->isIssuing());
        $this->assertSame(MembershipFeeCampaignStatus::Issued, $campaign->fresh()->status);
        $this->assertSame(2, $campaign->activityLogs()->where('action', 'campaign.invoices_issued')->sole()->metadata['issued']);
    }

    public function test_an_interrupted_issuance_releases_the_campaign(): void
    {
        Queue::fake();
        $this->actingAsAdmin();
        $campaign = $this->invoicedCampaign('Alice');
        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.issue', $campaign));

        Queue::pushed(IssueCampaignInvoicesJob::class)->sole()->failed(new RuntimeException('Timeout'));

        $this->assertFalse($campaign->fresh()->isIssuing());
        $this->assertSame(MembershipFeeCampaignStatus::Invoiced, $campaign->fresh()->status);
        $this->assertSame(
            ['L’émission a été interrompue. Relancez-la pour les factures restantes.'],
            $campaign->activityLogs()->where('action', 'campaign.invoices_issued')->sole()->metadata['errors'],
        );
    }

    public function test_a_reopened_campaign_bills_only_the_members_added_since(): void
    {
        $this->actingAsAdmin();
        $campaign = $this->invoicedCampaign('Alice');
        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.issue', $campaign));
        $firstInvoice = Invoice::sole();
        $this->member('Bob', 'Durand');
        // A later problem on an invoiced member must not block the others.
        BillingCustomer::query()->update(['city' => '']);

        $this->post(route('bo.invoicing.membership-fee-campaigns.reopen', $campaign))->assertSessionHasNoErrors();
        $this->put(route('bo.invoicing.membership-fee-campaigns.update', $campaign), [
            'year' => 2027,
            'name' => 'Cotisations 2027',
            'issue_date' => '2027-07-01',
            'due_date' => '2027-07-31',
        ])->assertSessionHasNoErrors();
        $this->billUninvoicedMembers($campaign);

        $secondInvoice = Invoice::whereKeyNot($firstInvoice->id)->sole();
        $this->assertSame('2027-07-31', $secondInvoice->due_date->toDateString());
        $this->assertSame('2027-0002', $secondInvoice->invoice_number);
        $this->assertSame(MembershipFeeCampaignStatus::Issued, $campaign->fresh()->status);
    }

    public function test_rejects_a_campaign_issue_date_outside_the_open_years(): void
    {
        $this->actingAsAdmin();
        $campaign = $this->campaign();
        $data = ['year' => 2019, 'name' => 'Cotisations 2019', 'issue_date' => '2019-01-01', 'due_date' => '2027-07-31'];
        $error = ['issue_date' => 'La date d’émission doit être comprise entre le 01.01.2026 et le 31.12.2028.'];

        $this->post(route('bo.invoicing.membership-fee-campaigns.store'), $data)->assertSessionHasErrors($error);
        $this->put(route('bo.invoicing.membership-fee-campaigns.update', $campaign), $data)->assertSessionHasErrors($error);

        $this->assertSame('2027-01-01', MembershipFeeCampaign::sole()->issue_date->toDateString());
    }

    public function test_the_year_of_an_invoiced_campaign_is_locked(): void
    {
        $this->actingAsAdmin();
        $campaign = $this->invoicedCampaign('Alice');
        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.issue', $campaign));
        $this->post(route('bo.invoicing.membership-fee-campaigns.reopen', $campaign));

        $this->put(route('bo.invoicing.membership-fee-campaigns.update', $campaign), [
            'year' => 2028,
            'name' => 'Cotisations 2028',
            'issue_date' => '2028-01-01',
            'due_date' => '2028-02-01',
        ])->assertSessionHasErrors('action');

        $this->assertSame(2027, $campaign->fresh()->year);
    }

    public function test_a_reopened_campaign_without_new_members_closes_again(): void
    {
        $this->actingAsAdmin();
        $campaign = $this->invoicedCampaign('Alice');
        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.issue', $campaign));
        $this->post(route('bo.invoicing.membership-fee-campaigns.reopen', $campaign));

        $this->post(route('bo.invoicing.membership-fee-campaigns.validate', $campaign))->assertSessionHas('success');
        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.generate', $campaign))->assertSessionHas('success');

        $this->assertDatabaseCount('invoices', 1);
        $this->assertSame(MembershipFeeCampaignStatus::Issued, $campaign->fresh()->status);
    }

    public function test_a_member_is_invoiced_again_after_their_invoice_was_cancelled(): void
    {
        $this->actingAsAdmin();
        $campaign = $this->invoicedCampaign('Alice');
        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.issue', $campaign));
        $cancelled = Invoice::sole();
        $campaignMember = MembershipFeeCampaignMember::sole();

        $this->post(route('bo.invoicing.membership-fee-campaigns.members.reinvoice', [$campaign, $campaignMember]))
            ->assertSessionHasErrors(['action' => 'Seul un membre dont la facture a été annulée peut être refacturé.']);

        $this->post(route('bo.invoicing.invoices.cancel', $cancelled), ['reason' => 'Erreur']);
        $this->post(route('bo.invoicing.membership-fee-campaigns.members.reinvoice', [$campaign, $campaignMember]))
            ->assertSessionHasNoErrors();
        $this->billUninvoicedMembers($campaign);

        $replacement = Invoice::whereKeyNot($cancelled->id)->sole();
        $this->assertSame(InvoiceStatus::Issued, $replacement->status);
        $this->assertSame($replacement->id, $campaignMember->fresh()->invoice_id);
        $this->assertSame(InvoiceStatus::Cancelled, $cancelled->fresh()->status);
    }

    public function test_deleting_a_campaign_draft_resets_the_campaign_to_validated(): void
    {
        $this->actingAsAdmin();
        $this->configureFeeTypes();
        $campaign = $this->campaign();
        $this->member('Alice', 'Martin');
        $this->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign));
        $this->post(route('bo.invoicing.membership-fee-campaigns.validate', $campaign));
        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.generate', $campaign));
        $invoice = Invoice::sole();

        $this->delete(route('bo.invoicing.invoices.destroy', $invoice))->assertRedirect();

        $this->assertSame(MembershipFeeCampaignStatus::Validated, $campaign->fresh()->status);
        $this->assertNull(MembershipFeeCampaignMember::sole()->invoice_id);
        $this->assertDatabaseHas('membership_fee_campaign_activity_logs', [
            'membership_fee_campaign_id' => $campaign->id,
            'action' => 'campaign.invoice_draft_deleted',
        ]);
    }

    public function test_deleting_from_the_list_keeps_the_page_and_filters(): void
    {
        $this->actingAsAdmin();
        $listUrl = route('bo.invoicing.membership-fee-campaigns.index', ['page' => 2, 'status' => 'draft']);

        $this->from($listUrl)
            ->delete(route('bo.invoicing.membership-fee-campaigns.destroy', $this->campaign()))
            ->assertRedirect($listUrl);
    }

    public function test_members_list_falls_back_to_the_last_page_of_its_own_campaign(): void
    {
        $this->actingAsAdmin();
        $this->configureFeeTypes();
        $campaign = $this->campaign();
        $this->member('Alice', 'Martin');
        $this->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign));
        $otherCampaign = MembershipFeeCampaign::factory()->create(['year' => $campaign->year + 1]);

        $this->get(route('bo.invoicing.membership-fee-campaigns.show', ['membershipFeeCampaign' => $campaign, 'page' => 4]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('members.current_page', 1)
                ->has('members.data', 1)
            );

        $this->get(route('bo.invoicing.membership-fee-campaigns.show', $otherCampaign))
            ->assertInertia(fn (Assert $page) => $page->has('members.data', 0));
    }

    public function test_deletes_a_campaign_and_its_draft_invoices(): void
    {
        $this->actingAsAdmin();
        $this->configureFeeTypes();
        $campaign = $this->campaign();
        $this->member('Alice', 'Martin');
        $this->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign));
        $this->post(route('bo.invoicing.membership-fee-campaigns.validate', $campaign));
        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.generate', $campaign));

        $this->assertSame(1, Invoice::where('status', InvoiceStatus::Draft)->count());
        $this->assertSame(1, BillingCustomer::count());

        $this->delete(route('bo.invoicing.membership-fee-campaigns.destroy', $campaign))
            ->assertRedirect(route('bo.invoicing.membership-fee-campaigns.index'))
            ->assertSessionHasNoErrors();

        $this->assertModelMissing($campaign);
        $this->assertDatabaseCount('membership_fee_campaigns', 0);
        $this->assertDatabaseCount('membership_fee_campaign_members', 0);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('invoice_items', 0);
        $this->assertDatabaseCount('billing_customers', 1);
    }

    public function test_rejects_deleting_a_campaign_with_an_issued_invoice(): void
    {
        $this->actingAsAdmin();
        $this->configureFeeTypes();
        $campaign = $this->campaign();
        $this->member('Alice', 'Martin');
        $this->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign));
        $this->post(route('bo.invoicing.membership-fee-campaigns.validate', $campaign));
        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.generate', $campaign));
        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.issue', $campaign));

        $this->delete(route('bo.invoicing.membership-fee-campaigns.destroy', $campaign))
            ->assertForbidden();

        $this->assertModelExists($campaign);
        $this->assertSame(1, Invoice::where('status', InvoiceStatus::Issued)->count());
    }

    public function test_rejects_base_recalculation_when_a_draft_invoice_exists(): void
    {
        $this->actingAsAdmin();
        $this->configureFeeTypes();
        $campaign = $this->campaign();
        $this->member('Alice', 'Martin');
        $this->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign));
        $this->post(route('bo.invoicing.membership-fee-campaigns.validate', $campaign));
        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.generate', $campaign));

        $this->post(route('bo.invoicing.membership-fee-campaigns.refresh-base-amounts', $campaign))
            ->assertForbidden();

        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_viewer_can_read_but_cannot_manage_campaigns(): void
    {
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['access backoffice', 'view invoices']);
        $campaign = MembershipFeeCampaign::factory()->create();

        $this->actingAs($viewer)->get(route('bo.invoicing.membership-fee-campaigns.show', $campaign))->assertOk();
        $this->actingAs($viewer)->get(route('bo.invoicing.membership-fee-campaigns.create'))->assertForbidden();
        $this->actingAs($viewer)->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign))->assertForbidden();
        $this->actingAs($viewer)->post(route('bo.invoicing.membership-fee-campaigns.refresh-base-amounts', $campaign))->assertForbidden();
        $this->actingAs($viewer)->delete(route('bo.invoicing.membership-fee-campaigns.destroy', $campaign))->assertForbidden();
    }

    private function actingAsAdmin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('admin');
        $this->actingAs($user);

        return $user;
    }

    /**
     * Campaign with one draft invoice per given first name.
     */
    private function invoicedCampaign(string ...$firstNames): MembershipFeeCampaign
    {
        $this->configureFeeTypes();
        $campaign = $this->campaign();

        foreach ($firstNames as $firstName) {
            $this->member($firstName, 'Martin');
        }

        $this->post(route('bo.invoicing.membership-fee-campaigns.preview', $campaign))->assertSessionHasNoErrors();
        $this->post(route('bo.invoicing.membership-fee-campaigns.validate', $campaign))->assertSessionHas('success');
        $this->post(route('bo.invoicing.membership-fee-campaigns.invoices.generate', $campaign))->assertSessionHas('success');

        return $campaign->refresh();
    }

    private function billUninvoicedMembers(MembershipFeeCampaign $campaign): void
    {
        foreach (['preview', 'validate', 'invoices.generate', 'invoices.issue'] as $step) {
            $this->post(route("bo.invoicing.membership-fee-campaigns.{$step}", $campaign))
                ->assertSessionHasNoErrors()
                ->assertSessionHas('success');
        }
    }

    private function configureFeeTypes(): void
    {
        MembershipFeeTypeModel::factory()->create([
            'name' => 'Cotisation membre actif',
            'member_status' => MemberStatus::ACTIVE,
            'amount_cents' => 15000,
        ]);

        MembershipFeeTypeModel::factory()->passive()->create([
            'amount_cents' => 5000,
        ]);
    }

    private function campaign(): MembershipFeeCampaign
    {
        return MembershipFeeCampaign::factory()->create([
            'year' => 2027,
            'name' => 'Cotisations 2027',
            'issue_date' => '2027-01-01',
            'due_date' => '2027-02-01',
            'status' => MembershipFeeCampaignStatus::Draft,
        ]);
    }

    private function member(string $firstName, string $lastName): Member
    {
        return Member::factory()->create([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => strtolower($firstName).'@example.test',
        ]);
    }
}
