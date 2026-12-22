<?php

namespace App\Domains\Invoicing\Providers;

use App\Domains\Invoicing\Console\RetryDocumentsCommand;
use App\Domains\Invoicing\Listeners\SyncBillingCustomerFromMember;
use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Models\CreditNote;
use App\Domains\Invoicing\Models\CreditNoteReversal;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Models\InvoicingSettings;
use App\Domains\Invoicing\Models\Payment;
use App\Domains\Invoicing\Services\FinancialDocumentGenerator;
use App\Domains\Invoicing\Services\InvoicingMemberData;
use App\Domains\Invoicing\Services\PdfFinancialDocumentGenerator;
use App\Events\MemberProfileUpdated;
use App\Services\MemberDataOwnerInterface;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class InvoicingServiceProvider extends ServiceProvider
{
    /**
     * Names stored in the polymorphic columns of the module, so that a class can be moved or renamed
     * without rewriting the archive. The map is not enforced: other parts of the application still
     * store class names.
     */
    private const MORPH_MAP = [
        'invoice' => Invoice::class,
        'credit_note' => CreditNote::class,
        'credit_note_reversal' => CreditNoteReversal::class,
        'payment' => Payment::class,
        'billing_customer' => BillingCustomer::class,
        'invoicing_settings' => InvoicingSettings::class,
    ];

    public function register(): void
    {
        $this->app->bind(FinancialDocumentGenerator::class, PdfFinancialDocumentGenerator::class);
        $this->app->tag(InvoicingMemberData::class, MemberDataOwnerInterface::class);
    }

    public function boot(): void
    {
        Relation::morphMap(self::MORPH_MAP);

        Event::listen(MemberProfileUpdated::class, SyncBillingCustomerFromMember::class);

        $this->commands([RetryDocumentsCommand::class]);
    }
}
