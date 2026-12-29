<?php

namespace Tests\Feature\BackOffice\Invoicing;

use App\Domains\Invoicing\Actions\Invoices\CreateInvoice;
use App\Domains\Invoicing\Data\InvoiceData;
use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Models\Payment;
use App\Domains\MembershipFees\Enums\CampaignMemberStatus;
use App\Domains\MembershipFees\Enums\MembershipFeeCampaignStatus;
use App\Domains\MembershipFees\Models\MembershipFeeCampaign;
use App\Domains\MembershipFees\Models\MembershipFeeCampaignMember;
use App\Domains\Register\Models\Ticket;
use App\Models\Member;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\IssuesInvoices;
use Tests\Support\TravelsToInvoicingYear;
use Tests\TestCase;

class MemberDeletionTest extends TestCase
{
    use IssuesInvoices;
    use RefreshDatabase;
    use TravelsToInvoicingYear;

    private User $actor;

    private Member $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actor = $this->invoicingAdmin();
        $this->member = Member::factory()->create(['first_name' => 'Jean', 'last_name' => 'Dupont']);
    }

    public function test_an_unused_billing_customer_is_deleted_with_the_member(): void
    {
        $customer = $this->billingCustomer();

        $this->deleteMember();

        $this->assertDatabaseMissing('members', ['id' => $this->member->id]);
        $this->assertModelMissing($customer);
        $this->assertDatabaseMissing('invoicing_audit_logs', [
            'auditable_type' => 'billing_customer',
            'auditable_id' => $customer->id,
        ]);
    }

    public function test_a_campaign_line_without_an_invoice_is_deleted_with_the_member(): void
    {
        $customer = $this->billingCustomer();
        $campaignMember = $this->campaignMember($customer);

        $this->deleteMember();

        $this->assertDatabaseMissing('members', ['id' => $this->member->id]);
        $this->assertModelMissing($campaignMember);
        $this->assertModelMissing($customer);
    }

    public function test_drafts_are_deleted_with_the_member(): void
    {
        $customer = $this->billingCustomer();
        $campaign = MembershipFeeCampaign::factory()->create(['status' => MembershipFeeCampaignStatus::Invoiced]);
        $campaignDraft = $this->draft($customer, $campaign);
        $campaignMember = $this->campaignMember($customer, $campaign, $campaignDraft);
        $oneOffDraft = $this->draft($customer);

        $this->deleteMember();

        $this->assertDatabaseMissing('members', ['id' => $this->member->id]);
        $this->assertModelMissing($campaignDraft);
        $this->assertModelMissing($oneOffDraft);
        $this->assertModelMissing($campaignMember);
        $this->assertModelMissing($customer);
        $this->assertSame(MembershipFeeCampaignStatus::Invoiced, $campaign->fresh()->status);
    }

    public function test_an_invoiced_customer_is_kept_and_closed_without_their_drafts(): void
    {
        $customer = $this->billingCustomer();
        $issued = Invoice::factory()->create(['billing_customer_id' => $customer->id, 'status' => InvoiceStatus::Issued]);
        $campaign = MembershipFeeCampaign::factory()->create();
        $invoicedLine = $this->campaignMember($customer, $campaign, $issued);
        $openLine = $this->campaignMember($customer, MembershipFeeCampaign::factory()->create(['year' => 2030]));
        $draft = $this->draft($customer);

        $this->deleteMember();

        $this->assertNotNull(Member::withTrashed()->findOrFail($this->member->id)->anonymized_at);
        $this->assertDatabaseHas('billing_customers', [
            'id' => $customer->id,
            'last_name' => 'Dupont',
            'address' => 'Rue du Lac 4',
            'sync_with_member' => false,
            'closed_at' => '2027-01-15 12:00:00',
        ]);
        $this->assertModelExists($issued);
        $this->assertModelExists($invoicedLine);
        $this->assertModelMissing($openLine);
        $this->assertModelMissing($draft);
    }

    public function test_a_cancelled_invoice_keeps_the_customer(): void
    {
        $customer = $this->billingCustomer();
        Invoice::factory()->create(['billing_customer_id' => $customer->id, 'status' => InvoiceStatus::Cancelled]);

        $this->deleteMember();

        $this->assertTrue($customer->fresh()->isClosed());
        $this->assertNotNull(Member::withTrashed()->findOrFail($this->member->id)->anonymized_at);
    }

    public function test_a_payment_keeps_the_customer(): void
    {
        $customer = $this->billingCustomer();
        Payment::factory()->for($customer)->create();

        $this->deleteMember();

        $this->assertTrue($customer->fresh()->isClosed());
        $this->assertNotNull(Member::withTrashed()->findOrFail($this->member->id)->anonymized_at);
    }

    public function test_a_member_kept_for_their_tickets_leaves_no_billing_customer(): void
    {
        $customer = $this->billingCustomer();
        Ticket::factory()->create(['member_id' => $this->member->id]);

        $this->deleteMember();

        $this->assertNotNull(Member::withTrashed()->findOrFail($this->member->id)->anonymized_at);
        $this->assertModelMissing($customer);
    }

    public function test_a_closed_customer_cannot_be_invoiced(): void
    {
        $customer = $this->billingCustomer();
        $customer->close();
        $open = BillingCustomer::factory()->create();

        $this->get(route('bo.invoicing.invoices.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('billingCustomers', 1)
                ->where('billingCustomers.0.id', $open->id)
            );
        $this->post(route('bo.invoicing.invoices.store'), [...$this->invoiceInput($customer), 'billing_customer_ids' => [$customer->id]])
            ->assertSessionHasErrors(['billing_customer_ids.0' => 'Un des clients sélectionnés est introuvable ou clôturé.']);

        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_the_draft_of_a_closed_customer_cannot_be_issued(): void
    {
        $customer = $this->billingCustomer();
        $draft = $this->draft($customer);
        $customer->close();

        $this->post(route('bo.invoicing.invoices.issue', $draft))->assertSessionHasErrors([
            'action' => "La facture #{$draft->id} ne peut pas être émise : le client de facturation est clôturé.",
        ]);

        $this->assertTrue($draft->fresh()->isDraft());
    }

    public function test_the_invoice_of_a_closed_customer_can_still_be_paid(): void
    {
        $invoice = $this->issueInvoice(actor: $this->actor);
        $invoice->billingCustomer->close();

        $this->post(route('bo.invoicing.invoices.payments.store', $invoice), [
            'amount' => '150.00',
            'payment_date' => '2027-01-15',
            'method' => 'bank_transfer',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();

        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);
    }

    private function billingCustomer(): BillingCustomer
    {
        return BillingCustomer::factory()->forMember($this->member)->create(['address' => 'Rue du Lac 4']);
    }

    private function campaignMember(
        BillingCustomer $customer,
        ?MembershipFeeCampaign $campaign = null,
        ?Invoice $invoice = null,
    ): MembershipFeeCampaignMember {
        return MembershipFeeCampaignMember::factory()->create([
            'membership_fee_campaign_id' => $campaign ?? MembershipFeeCampaign::factory(),
            'member_id' => $this->member->id,
            'billing_customer_id' => $customer->id,
            'status' => $invoice === null ? CampaignMemberStatus::Pending : CampaignMemberStatus::Validated,
            'invoice_id' => $invoice?->id,
        ]);
    }

    private function draft(BillingCustomer $customer, ?MembershipFeeCampaign $source = null): Invoice
    {
        return app(CreateInvoice::class)->execute(
            InvoiceData::fromArray($this->invoiceInput($customer)),
            $this->actor,
            $source,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function invoiceInput(BillingCustomer $customer): array
    {
        return [
            'billing_customer_id' => $customer->id,
            'delivery_method' => 'postal',
            'issue_date' => '2027-01-15',
            'due_date' => '2027-02-14',
            'items' => [
                ['type' => 'fee', 'description' => 'Cotisation', 'quantity' => '1', 'unit_price' => '150.00'],
            ],
        ];
    }

    private function deleteMember(): void
    {
        $this->delete(route('bo.members.force-delete', $this->member), ['confirmation' => 'Jean Dupont'])
            ->assertRedirect(route('bo.members.index'))
            ->assertSessionHasNoErrors();
    }
}
