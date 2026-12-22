<?php

namespace Tests\Feature\BackOffice\Invoicing;

use App\Domains\Invoicing\Enums\PaymentMethod;
use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Models\InvoicingAuditLog;
use App\Domains\Invoicing\Models\InvoicingSettings;
use App\Domains\Invoicing\Models\Payment;
use App\Domains\MembershipFees\Models\MembershipFeeType;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\Support\IssuesInvoices;
use Tests\Support\TravelsToInvoicingYear;
use Tests\TestCase;

class AuditHistoryTest extends TestCase
{
    use IssuesInvoices;
    use RefreshDatabase;
    use TravelsToInvoicingYear;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actor = $this->invoicingAdmin();
    }

    public function test_payment_edits_stay_visible_after_the_activity_log_is_pruned(): void
    {
        $payment = Payment::factory()->create([
            'amount_cents' => 10000,
            'payment_date' => '2027-02-20',
            'method' => PaymentMethod::Cash,
            'reference' => null,
            'notes' => null,
        ]);
        $this->put(route('bo.invoicing.payments.update', $payment), [
            'amount' => '120.00',
            'payment_date' => '2027-02-21',
            'method' => PaymentMethod::Card->value,
            'reference' => 'Corrigé',
        ])->assertSessionHasNoErrors();

        $this->travel(2)->months();
        $this->artisan('activitylogs:prune')->assertSuccessful();

        $this->get(route('bo.invoicing.payments.show', $payment))
            ->assertInertia(fn (Assert $page) => $page
                ->has('auditLogs', 2)
                ->where('auditLogs.0.action_label', 'Modification')
                ->where('auditLogs.0.user_name', $this->actor->name)
                ->where('auditLogs.0.changes', [
                    ['label' => 'Montant', 'old' => 'CHF 100.00', 'new' => 'CHF 120.00'],
                    ['label' => 'Moyen de paiement', 'old' => PaymentMethod::Cash->label(), 'new' => PaymentMethod::Card->label()],
                    ['label' => 'Date du paiement', 'old' => '20.02.2027', 'new' => '21.02.2027'],
                    ['label' => 'Référence', 'old' => '—', 'new' => 'Corrigé'],
                ])
                ->where('auditLogs.1.action_label', 'Création')
            );
    }

    public function test_iban_changes_are_shown_on_the_settings_page(): void
    {
        $settings = InvoicingSettings::firstOrFail();
        $oldIban = $settings->creditor_iban;

        $this->put(route('bo.invoicing.settings.update'), [
            ...$settings->only(['creditor_name', 'creditor_address', 'creditor_postal_code', 'creditor_city', 'creditor_country']),
            'envelope_window' => $settings->envelope_window->value,
            'reply_to_email' => $settings->reply_to_email,
            'creditor_iban' => 'CH5604835012345678009',
        ])->assertSessionHasNoErrors();

        $this->get(route('bo.invoicing.settings.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auditLogs.0.user_name', $this->actor->name)
                ->where('auditLogs.0.changes', [
                    ['label' => 'IBAN', 'old' => $oldIban, 'new' => 'CH5604835012345678009'],
                ])
            );
    }

    public function test_fee_type_and_billing_customer_changes_are_shown_on_their_pages(): void
    {
        $feeType = MembershipFeeType::factory()->create(['amount_cents' => 15000]);
        $feeType->update(['amount_cents' => 18000]);
        $customer = BillingCustomer::factory()->create(['city' => 'Lausanne']);
        $customer->update(['city' => 'Lavigny']);

        $this->get(route('bo.invoicing.membership-fee-types.edit', $feeType))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auditLogs.0.changes', [['label' => 'Montant', 'old' => 'CHF 150.00', 'new' => 'CHF 180.00']])
            );
        $this->get(route('bo.invoicing.billing-customers.edit', $customer))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auditLogs.0.changes', [['label' => 'Ville', 'old' => 'Lausanne', 'new' => 'Lavigny']])
            );
    }

    public function test_deleting_a_billing_customer_erases_their_history(): void
    {
        $customer = BillingCustomer::factory()->create();
        $customer->update(['address' => 'Rue du Lac 4']);

        $this->delete(route('bo.invoicing.billing-customers.destroy', $customer))->assertSessionHasNoErrors();

        $this->assertModelMissing($customer);
        $this->assertDatabaseMissing('invoicing_audit_logs', [
            'auditable_type' => $customer->getMorphClass(),
            'auditable_id' => $customer->id,
        ]);
    }

    public function test_history_cannot_be_rewritten(): void
    {
        Payment::factory()->create();
        $log = InvoicingAuditLog::query()->firstOrFail();

        $this->expectException(LogicException::class);

        $log->update(['action' => 'deleted']);
    }
}
