<?php

namespace App\Domains\Invoicing\Actions\Invoices;

use App\Domains\Invoicing\Enums\FinancialDocumentStatus;
use App\Domains\Invoicing\Exceptions\InvoiceNotIssuable;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Services\InvoicingSettingsService;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Issues a selection of drafts in the order they were created. Each one is issued on its own: a draft
 * that cannot be issued stays a draft and does not stop the others.
 */
class IssueInvoices
{
    public function __construct(
        private readonly IssueInvoice $issueInvoice,
        private readonly InvoicingSettingsService $settings,
    ) {}

    /**
     * @param  array<int, int>  $invoiceIds
     * @return array{issued: int, without_document: int, errors: array<int, string>}
     */
    public function execute(array $invoiceIds, User $actor): array
    {
        $this->settings->assertConfigured();

        $result = ['issued' => 0, 'without_document' => 0, 'errors' => []];

        foreach (Invoice::query()->whereKey($invoiceIds)->orderBy('id')->get() as $invoice) {
            try {
                $issued = $this->issueInvoice->execute($invoice, $actor);
            } catch (InvoiceNotIssuable $exception) {
                $result['errors'][] = "{$invoice->recipient_name} : {$exception->getMessage()}";

                continue;
            } catch (Throwable $exception) {
                report($exception);
                Log::error('Invoice issuance failed', [
                    'invoice_id' => $invoice->id,
                    'user_id' => $actor->id,
                    'exception' => $exception,
                ]);
                $result['errors'][] = "{$invoice->recipient_name} : La facture #{$invoice->id} n’a pas pu être émise.";

                continue;
            }

            $result['issued']++;

            if ($issued->document?->status === FinancialDocumentStatus::Failed) {
                $result['without_document']++;
            }
        }

        return $result;
    }
}
