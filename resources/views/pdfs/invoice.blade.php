<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    @include('pdfs.partials.style')
</head>
<body>
    <div class="page-top">
        @if ($envelopeWindow === 'right')
            <table class="brand-left">
                <tr>
                    <td class="brand-logo">@inlinedImage(resource_path('images/icon-512x512.png'))</td>
                    <td>
                        <div class="brand-name">{{ $invoice->creditor_name }}</div>
                        <div class="brand-meta">
                            @if (filled($invoice->creditor_address))
                                {{ $invoice->creditor_address }}<br>
                            @endif
                            {{ $invoice->creditor_postal_code }} {{ $invoice->creditor_city }}<br>
                            {{ $invoice->creditor_country }} · {{ $invoice->creditor_iban }}
                        </div>
                    </td>
                </tr>
            </table>
        @else
            <table class="brand-right">
                <tr>
                    <td class="right">
                        <div class="brand-name">{{ $invoice->creditor_name }}</div>
                        <div class="brand-meta">
                            @if (filled($invoice->creditor_address))
                                {{ $invoice->creditor_address }}<br>
                            @endif
                            {{ $invoice->creditor_postal_code }} {{ $invoice->creditor_city }}<br>
                            {{ $invoice->creditor_country }} · {{ $invoice->creditor_iban }}
                        </div>
                    </td>
                    <td class="brand-logo">@inlinedImage(resource_path('images/icon-512x512.png'))</td>
                </tr>
            </table>
        @endif

        <div class="address-window window-{{ $envelopeWindow }}">
            <div class="party">
                <strong>{{ $invoice->recipient_name }}</strong><br>
                {{ $invoice->recipient_address }}<br>
                {{ $invoice->recipient_postal_code }} {{ $invoice->recipient_city }}
                @if (strtoupper($invoice->recipient_country) !== 'CH')
                    <br>{{ $invoice->recipient_country }}
                @endif
            </div>
        </div>

    </div>

    <div class="doc-summary">
        <div><span class="type">Facture</span><span class="ref">{{ $invoice->invoice_number }}</span>@if (filled($invoice->subject))<span class="subject"> · {{ $invoice->subject }}</span>@endif</div>
        <div class="meta">
            Émise le {{ $invoice->issue_date?->format('d.m.Y') }}@if ($invoice->requiresPayment()) · Échéance le {{ $invoice->due_date?->format('d.m.Y') }}@endif · {{ $invoice->currency->value }}
        </div>
    </div>

    <table class="lines compact">
        <thead>
            <tr>
                <th>Description</th>
                <th class="right">Quantité</th>
                <th class="right">Prix unitaire</th>
                <th class="right">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->items as $item)
                <tr>
                    <td>{{ $item->description }}</td>
                    <td class="right">{{ rtrim(rtrim(number_format((float) $item->quantity, 3, '.', ''), '0'), '.') }}</td>
                    <td class="right">{{ number_format($item->unit_price_cents / 100, 2, '.', ' ') }}</td>
                    <td class="right">{{ number_format($item->total_cents / 100, 2, '.', ' ') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="closing">
        <table class="totals compact">
            <tr>
                <td>Sous-total</td>
                <td class="right">{{ number_format($invoice->subtotal_cents / 100, 2, '.', ' ') }}</td>
            </tr>
            @if ($invoice->total_cents !== $invoice->subtotal_cents)
                <tr>
                    <td>Rabais</td>
                    <td class="right">{{ number_format(($invoice->total_cents - $invoice->subtotal_cents) / 100, 2, '.', ' ') }}</td>
                </tr>
            @endif
            <tr class="grand">
                <td>Total</td>
                <td class="right">{{ number_format($invoice->total_cents / 100, 2, '.', ' ') }} {{ $invoice->currency->value }}</td>
            </tr>
        </table>

        @if ($invoice->requiresPayment())
            <div class="payment-request">
                Prière de payer le montant total jusqu’au {{ $invoice->due_date?->format('d.m.Y') }} en utilisant la référence de paiement ci-dessous.
            </div>
            <div class="qr-bill-space"></div>
        @else
            <div class="note">Aucun paiement n’est requis pour cette facture.</div>
        @endif
    </div>
</body>
</html>
