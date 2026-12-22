<?php

namespace Tests\Unit\Models;

use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Models\CreditNote;
use App\Domains\Invoicing\Models\CreditNoteReversal;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Models\InvoicingSettings;
use App\Domains\Invoicing\Models\Payment;
use App\Domains\MembershipFees\Models\MembershipFeeCampaign;
use App\Domains\MembershipFees\Models\MembershipFeeType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * These names are stored in the database: changing one orphans the archived PDF or the history of every existing row.
 */
class InvoicingMorphMapTest extends TestCase
{
    /**
     * @param  class-string<Model>  $model
     */
    #[TestWith([Invoice::class, 'invoice'])]
    #[TestWith([CreditNote::class, 'credit_note'])]
    #[TestWith([CreditNoteReversal::class, 'credit_note_reversal'])]
    #[TestWith([Payment::class, 'payment'])]
    #[TestWith([BillingCustomer::class, 'billing_customer'])]
    #[TestWith([InvoicingSettings::class, 'invoicing_settings'])]
    #[TestWith([MembershipFeeCampaign::class, 'membership_fee_campaign'])]
    #[TestWith([MembershipFeeType::class, 'membership_fee_type'])]
    public function test_invoicing_models_are_stored_under_a_stable_name(string $model, string $name): void
    {
        $this->assertSame($name, (new $model)->getMorphClass());
    }

    #[TestWith([User::class])]
    #[TestWith([Product::class])]
    public function test_other_models_keep_their_class_name(string $model): void
    {
        $this->assertSame($model, (new $model)->getMorphClass());
    }
}
