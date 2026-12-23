<?php

namespace App\Domains\Invoicing\Models;

use App\Domains\Invoicing\Contracts\Auditable;
use App\Domains\Invoicing\Enums\EnvelopeWindow;
use App\Domains\Invoicing\Models\Concerns\HasAuditTrail;
use App\Models\User;
use Database\Factories\Domains\Invoicing\Models\InvoicingSettingsFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string|null $creditor_address
 * @property EnvelopeWindow $envelope_window
 * @property string|null $reply_to_email
 */
class InvoicingSettings extends Model implements Auditable
{
    /** @use HasFactory<InvoicingSettingsFactory> */
    use HasAuditTrail, HasFactory;

    protected $fillable = [
        'creditor_name',
        'creditor_address',
        'creditor_postal_code',
        'creditor_city',
        'creditor_country',
        'creditor_iban',
        'reply_to_email',
        'envelope_window',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    public static function auditedAttributes(): array
    {
        return [
            'creditor_name' => 'Nom du créancier',
            'creditor_address' => 'Adresse',
            'creditor_postal_code' => 'Code postal',
            'creditor_city' => 'Localité',
            'creditor_country' => 'Pays',
            'creditor_iban' => 'IBAN',
            'reply_to_email' => 'Adresse de réponse',
            'envelope_window' => 'Fenêtre de l’enveloppe',
        ];
    }

    protected function casts(): array
    {
        return [
            'envelope_window' => EnvelopeWindow::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
