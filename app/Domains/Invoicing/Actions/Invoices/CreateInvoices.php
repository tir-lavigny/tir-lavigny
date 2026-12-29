<?php

namespace App\Domains\Invoicing\Actions\Invoices;

use App\Domains\Invoicing\Actions\Customers\SyncMemberBillingCustomer;
use App\Domains\Invoicing\Data\InvoiceTemplateData;
use App\Domains\Invoicing\Enums\InvoiceDeliveryMethod;
use App\Domains\Invoicing\Exceptions\RecipientsNotInvoiceable;
use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Services\BillingAddressValidator;
use App\Domains\Invoicing\Services\InvoicingSettingsService;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates the same draft for several customers: one for each of them, or none when one of them cannot
 * be invoiced.
 */
class CreateInvoices
{
    public function __construct(
        private readonly CreateInvoice $createInvoice,
        private readonly SyncMemberBillingCustomer $syncBillingCustomer,
        private readonly BillingAddressValidator $addressValidator,
        private readonly InvoicingSettingsService $settings,
    ) {}

    /**
     * @param  array<int, int>  $billingCustomerIds
     * @param  array<int, int>  $memberIds  Members to invoice, whose billing customer is created when they have none.
     * @return Collection<int, Invoice>
     */
    public function execute(InvoiceTemplateData $template, array $billingCustomerIds, array $memberIds, User $actor): Collection
    {
        $this->settings->assertConfigured();

        return DB::transaction(function () use ($template, $billingCustomerIds, $memberIds, $actor): Collection {
            $recipients = $this->recipients($billingCustomerIds, $memberIds);

            $this->assertInvoiceable($recipients, $template);

            return $recipients->map(
                fn (BillingCustomer $recipient): Invoice => $this->createInvoice->execute($template->for($recipient), $actor),
            );
        });
    }

    /**
     * Sorted by name, so that the invoices are numbered in that order when they are issued together.
     *
     * @param  array<int, int>  $billingCustomerIds
     * @param  array<int, int>  $memberIds
     * @return Collection<int, BillingCustomer>
     */
    private function recipients(array $billingCustomerIds, array $memberIds): Collection
    {
        $memberCustomers = Member::query()
            ->whereKey($memberIds)
            ->get()
            ->map(fn (Member $member): BillingCustomer => $this->billingCustomerOf($member));

        return BillingCustomer::query()
            ->whereKey($billingCustomerIds)
            ->get()
            ->toBase()
            ->concat($memberCustomers)
            ->unique('id')
            ->sortBy(fn (BillingCustomer $recipient): string => Str::lower(Str::ascii($recipient->displayName())))
            ->values();
    }

    private function billingCustomerOf(Member $member): BillingCustomer
    {
        return BillingCustomer::query()->where('member_id', $member->id)->first()
            ?? $this->syncBillingCustomer->execute($member);
    }

    /**
     * @param  Collection<int, BillingCustomer>  $recipients
     */
    private function assertInvoiceable(Collection $recipients, InvoiceTemplateData $template): void
    {
        $reasons = [];

        foreach ($recipients as $recipient) {
            $errors = $this->addressValidator->errors($recipient);

            if ($template->deliveryMethodFor($recipient) === InvoiceDeliveryMethod::Email && blank($recipient->email)) {
                $errors[] = 'L’adresse email est manquante pour un envoi par email.';
            }

            if ($errors !== []) {
                $reasons[] = $recipient->displayName().' : '.Str::lcfirst(implode(' ', $errors));
            }
        }

        if ($reasons !== []) {
            throw RecipientsNotInvoiceable::because($reasons);
        }
    }
}
