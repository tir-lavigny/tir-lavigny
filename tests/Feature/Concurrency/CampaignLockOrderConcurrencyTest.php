<?php

namespace Tests\Feature\Concurrency;

use App\Domains\Invoicing\Actions\Invoices\CreateInvoice;
use App\Domains\Invoicing\Data\InvoiceData;
use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\MembershipFees\Enums\CampaignMemberStatus;
use App\Domains\MembershipFees\Enums\MembershipFeeCampaignStatus;
use App\Domains\MembershipFees\Models\MembershipFeeCampaign;
use App\Domains\MembershipFees\Models\MembershipFeeCampaignMember;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Generating or refreshing a campaign locks the campaign, then its members and invoices. An action on a single
 * member or draft which takes these locks in the reverse order makes one of the two fail with a deadlock.
 */
#[Group('concurrency')]
class CampaignLockOrderConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    protected function setUpTraits(): array
    {
        $driver = config('database.default');
        $connection = config("database.connections.{$driver}.driver");

        if (! in_array($connection, ['mysql', 'mariadb'], true) || env('RUN_CONCURRENCY_TESTS') !== '1') {
            $this->markTestSkipped('Requires a MariaDB test connection and RUN_CONCURRENCY_TESTS=1.');
        }

        return parent::setUpTraits();
    }

    #[TestWith(['ExcludeCampaignMember', 'pending', '$member, $actor'], 'exclude')]
    #[TestWith(['IncludeCampaignMember', 'excluded', '$member, $actor'], 'include')]
    #[TestWith(['ValidateCampaignMember', 'pending', '$member, $actor'], 'validate')]
    #[TestWith(['UpdateCampaignMemberDiscount', 'pending', '$member, 100, "Test", $actor'], 'discount')]
    #[TestWith(['UpdateCampaignMemberDelivery', 'pending', '$member, App\Domains\Invoicing\Enums\InvoiceDeliveryMethod::Postal, $actor'], 'delivery')]
    #[TestWith(['ReinvoiceCampaignMember', 'invoice cancelled', '$member, $actor'], 'reinvoice')]
    public function test_a_member_action_waits_for_a_campaign_action(string $action, string $state, string $arguments): void
    {
        $actor = User::factory()->create();
        $campaign = MembershipFeeCampaign::factory()->create(['status' => MembershipFeeCampaignStatus::Preview]);
        $member = MembershipFeeCampaignMember::factory()->for($campaign, 'campaign')->create(match ($state) {
            'invoice cancelled' => [
                'status' => CampaignMemberStatus::Validated,
                'invoice_id' => Invoice::factory()->create(['status' => InvoiceStatus::Cancelled])->id,
            ],
            default => ['status' => CampaignMemberStatus::from($state)],
        });

        $output = $this->runWhileCampaignIsLocked(
            $campaign,
            <<<PHP
            \$member = App\Domains\MembershipFees\Models\MembershipFeeCampaignMember::findOrFail((int) \$argv[1]);
            \$actor = App\Models\User::findOrFail((int) \$argv[2]);
            app(App\Domains\MembershipFees\Actions\\{$action}::class)->execute({$arguments});
            PHP,
            [(string) $member->id, (string) $actor->id],
            fn () => $campaign->members()->lockForUpdate()->get(),
        );

        $this->assertSame('ok', $output);
    }

    public function test_deleting_a_campaign_draft_waits_for_a_campaign_action(): void
    {
        $actor = User::factory()->create();
        $campaign = MembershipFeeCampaign::factory()->create(['status' => MembershipFeeCampaignStatus::Invoiced]);
        $member = MembershipFeeCampaignMember::factory()->for($campaign, 'campaign')->create();
        $invoice = app(CreateInvoice::class)->execute(InvoiceData::fromArray([
            'billing_customer_id' => $member->billing_customer_id,
            'delivery_method' => 'email',
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addMonth()->toDateString(),
            'items' => [['type' => 'fee', 'description' => 'Cotisation', 'quantity' => '1', 'unit_price' => '100.00']],
        ]), $actor, $campaign);

        $output = $this->runWhileCampaignIsLocked(
            $campaign,
            <<<'PHP'
            app(App\Domains\Invoicing\Actions\Invoices\DeleteDraftInvoice::class)->execute(
                App\Domains\Invoicing\Models\Invoice::findOrFail((int) $argv[1]),
                App\Models\User::findOrFail((int) $argv[2]),
            );
            PHP,
            [(string) $invoice->id, (string) $actor->id],
            fn () => $campaign->invoices()->lockForUpdate()->get(),
        );

        $this->assertSame('ok', $output);
        $this->assertModelMissing($invoice);
    }

    /**
     * Locks the campaign, lets the worker run until it waits for a lock, then takes the remaining locks.
     *
     * @param  array<int, string>  $arguments
     * @param  callable(): mixed  $lockRemaining
     * @return string "ok" or the exception message of the worker.
     */
    private function runWhileCampaignIsLocked(
        MembershipFeeCampaign $campaign,
        string $code,
        array $arguments,
        callable $lockRemaining,
    ): string {
        $script = tempnam(sys_get_temp_dir(), 'campaign-lock-order-');
        file_put_contents($script, <<<PHP
<?php
require getcwd().'/vendor/autoload.php';
\$app = require getcwd().'/bootstrap/app.php';
\$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

try {
    {$code}
    echo 'ok';
} catch (Throwable \$exception) {
    echo \$exception->getMessage();
}
PHP);
        $process = new Process([PHP_BINARY, $script, ...$arguments], base_path());

        try {
            DB::transaction(function () use ($campaign, $process, $lockRemaining): void {
                MembershipFeeCampaign::query()->lockForUpdate()->findOrFail($campaign->id);
                $process->start();
                $this->waitForLockWait();
                $lockRemaining();
            });

            $process->wait();
            $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());

            return trim($process->getOutput());
        } finally {
            $process->stop(0);
            @unlink($script);
        }
    }

    private function waitForLockWait(): void
    {
        $deadline = microtime(true) + 30;

        do {
            usleep(200_000);

            $waiting = (int) DB::scalar("select count(*) from information_schema.innodb_trx where trx_state = 'LOCK WAIT'");
        } while ($waiting === 0 && microtime(true) < $deadline);

        $this->assertSame(1, $waiting, 'The worker did not reach the campaign lock.');
    }
}
