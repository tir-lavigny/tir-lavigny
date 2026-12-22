<?php

namespace Tests\Feature\BackOffice\Invoicing;

use App\Domains\Invoicing\Actions\Reminders\SendInvoiceReminderEmail;
use App\Domains\Invoicing\Mail\InvoiceIssuedMail;
use App\Domains\Invoicing\Mail\InvoiceReminderMail;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;
use Tests\Support\IssuesInvoices;
use Tests\Support\TravelsToInvoicingYear;
use Tests\TestCase;

class InvoiceEmailLogoTest extends TestCase
{
    use IssuesInvoices;
    use RefreshDatabase;
    use TravelsToInvoicingYear;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function send(Mailable $mail): Email
    {
        Mail::to('alice@example.test')->send($mail);

        $transport = Mail::mailer()->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $email = $transport->messages()->last()->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $email);

        return $email;
    }

    private function assertLogoIsEmbedded(Email $email): void
    {
        $logo = file_get_contents(resource_path('images/icon-512x512.png'));
        $inlineLogos = array_filter(
            $email->getAttachments(),
            fn (DataPart $part): bool => $part->getDisposition() === 'inline' && $part->getBody() === $logo,
        );

        $this->assertCount(1, $inlineLogos);
        $this->assertStringContainsString('cid:', (string) $email->getHtmlBody());
    }

    public function test_the_invoice_email_embeds_the_logo(): void
    {
        $invoice = $this->issueInvoice();

        $email = $this->send(new InvoiceIssuedMail($invoice, '%PDF-1.4 invoice'));

        $this->assertLogoIsEmbedded($email);
    }

    public function test_the_reminder_email_embeds_the_logo(): void
    {
        Queue::fake();
        $invoice = $this->issueInvoice();
        $this->travelTo('2027-03-01 12:00:00');
        $reminder = app(SendInvoiceReminderEmail::class)->execute($invoice, User::firstOrFail());

        $email = $this->send(new InvoiceReminderMail($invoice, $reminder, '%PDF-1.4 reminder'));

        $this->assertLogoIsEmbedded($email);
    }
}
