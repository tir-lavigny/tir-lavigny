<?php

namespace Tests\Feature\Concurrency;

use App\Domains\Invoicing\Actions\Invoices\CreateInvoice;
use App\Domains\Invoicing\Actions\Invoices\IssueInvoice;
use App\Domains\Invoicing\Actions\Payments\RegisterPayment;
use App\Domains\Invoicing\Data\InvoiceData;
use App\Domains\Invoicing\Data\PaymentData;
use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\Invoicing\Enums\PaymentMethod;
use App\Domains\Invoicing\Exceptions\PaymentException;
use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Models\InvoicePayment;
use App\Domains\Invoicing\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;

#[Group('concurrency')]
class PaymentAllocationConcurrencyTest extends ConcurrencyTestCase
{
    public function test_concurrent_payment_allocations_cannot_over_allocate(): void
    {
        $actor = User::factory()->create();
        $customer = BillingCustomer::factory()->create();
        $invoice = app(CreateInvoice::class)->execute(InvoiceData::fromArray([
            'billing_customer_id' => $customer->id,
            'delivery_method' => 'email',
            'issue_date' => now()->format('Y-01-15'),
            'due_date' => now()->format('Y-02-14'),
            'items' => [['type' => 'fee', 'description' => 'Prestation', 'quantity' => '1', 'unit_price' => '100.00']],
        ]), $actor);
        $invoice = app(IssueInvoice::class)->execute($invoice, $actor);

        $payment = app(RegisterPayment::class)->execute(
            new PaymentData(10000, PaymentMethod::BankTransfer, CarbonImmutable::parse('2027-02-20'), 'CONCURRENT'),
            (string) Str::uuid(),
            $actor,
        );

        $script = tempnam(sys_get_temp_dir(), 'payment-allocation-');
        file_put_contents($script, <<<'PHP'
<?php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

try {
    app(App\Domains\Invoicing\Actions\Payments\AllocatePayment::class)->execute(
        App\Domains\Invoicing\Models\Payment::findOrFail((int) $argv[1]),
        App\Domains\Invoicing\Models\Invoice::findOrFail((int) $argv[2]),
        6000,
        App\Models\User::findOrFail((int) $argv[3]),
    );
    echo 'ok';
} catch (Throwable $exception) {
    echo 'error';
}
PHP);

        $processes = [
            new Process([PHP_BINARY, $script, (string) $payment->id, (string) $invoice->id, (string) $actor->id], base_path()),
            new Process([PHP_BINARY, $script, (string) $payment->id, (string) $invoice->id, (string) $actor->id], base_path()),
        ];

        try {
            foreach ($processes as $process) {
                $process->start();
            }

            foreach ($processes as $process) {
                $process->wait();

                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
            }

            $results = array_map(fn (Process $process): string => trim($process->getOutput()), $processes);
            sort($results);

            $this->assertSame(['error', 'ok'], $results);
            $this->assertSame(6000, (int) InvoicePayment::query()
                ->where('payment_id', $payment->id)
                ->where('invoice_id', $invoice->id)
                ->sum('amount_cents'));
        } finally {
            @unlink($script);
        }
    }

    public function test_concurrent_payment_registrations_cannot_overpay_an_invoice(): void
    {
        $actor = User::factory()->create();
        $invoice = $this->issuedInvoice($actor);

        $results = $this->runWhileLocked($invoice, <<<'PHP'
app(App\Domains\Invoicing\Actions\Payments\RegisterPayment::class)->execute(
    new App\Domains\Invoicing\Data\PaymentData(
        10000,
        App\Domains\Invoicing\Enums\PaymentMethod::BankTransfer,
        Carbon\CarbonImmutable::parse('2027-02-20'),
    ),
    $argv[1],
    App\Models\User::findOrFail((int) $argv[2]),
    App\Domains\Invoicing\Models\Invoice::findOrFail((int) $argv[3]),
);
PHP, [
            [(string) Str::uuid(), (string) $actor->id, (string) $invoice->id],
            [(string) Str::uuid(), (string) $actor->id, (string) $invoice->id],
        ]);

        $this->assertSame([PaymentException::amountExceedsInvoice()->getMessage(), 'ok'], $results);
        $this->assertSame(10000, (int) $invoice->paymentAllocations()->sum('amount_cents'));
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);
    }

    public function test_concurrent_allocations_of_different_payments_cannot_overpay_an_invoice(): void
    {
        $actor = User::factory()->create();
        $invoice = $this->issuedInvoice($actor);
        $payments = Payment::factory()->count(2)->create(['amount_cents' => 10000]);

        $results = $this->runWhileLocked($invoice, <<<'PHP'
app(App\Domains\Invoicing\Actions\Payments\AllocatePayment::class)->execute(
    App\Domains\Invoicing\Models\Payment::findOrFail((int) $argv[4]),
    App\Domains\Invoicing\Models\Invoice::findOrFail((int) $argv[3]),
    10000,
    App\Models\User::findOrFail((int) $argv[2]),
    $argv[1],
);
PHP, $payments->map(fn (Payment $payment): array => [
            (string) Str::uuid(), (string) $actor->id, (string) $invoice->id, (string) $payment->id,
        ])->all());

        $this->assertSame([PaymentException::amountExceedsInvoice()->getMessage(), 'ok'], $results);
        $this->assertSame(10000, (int) $invoice->paymentAllocations()->sum('amount_cents'));
        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);
    }

    private function issuedInvoice(User $actor): Invoice
    {
        $invoice = app(CreateInvoice::class)->execute(InvoiceData::fromArray([
            'billing_customer_id' => BillingCustomer::factory()->create()->id,
            'delivery_method' => 'email',
            'issue_date' => now()->format('Y-01-15'),
            'due_date' => now()->format('Y-02-14'),
            'items' => [['type' => 'fee', 'description' => 'Prestation', 'quantity' => '1', 'unit_price' => '100.00']],
        ]), $actor);

        return app(IssueInvoice::class)->execute($invoice, $actor);
    }
}
