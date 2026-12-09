@php
    $isEn = request('locale')
        ? request('locale') === 'en'
        : !$ordine->isItalianShipping();

    $customerName = trim(($ordine->customer->nome ?? '') . ' ' . ($ordine->customer->cognome ?? ''));
    if (empty($customerName)) {
        $customerName = $ordine->spedizione_nome ?: ($isEn ? 'Customer' : 'Cliente');
    }

    $siteLogo = \App\Models\Setting::where('key', 'site_logo')->value('value');
    $logoCandidates = array_filter([
        public_path('images/bicap-logo-popup.png'),
        storage_path('app/public/logo-bicap.png'),
        $siteLogo ? public_path(ltrim($siteLogo, '/')) : null,
        public_path('storage/logo-bicap.png'),
    ]);
    $logoDataUri = null;
    foreach ($logoCandidates as $cand) {
        if (file_exists($cand) && is_file($cand)) {
            $ext = strtolower(pathinfo($cand, PATHINFO_EXTENSION));
            $mime = match($ext) {
                'svg' => 'image/svg+xml',
                'jpg', 'jpeg' => 'image/jpeg',
                'webp' => 'image/webp',
                default => 'image/png',
            };
            $logoDataUri = "data:{$mime};base64," . base64_encode(file_get_contents($cand));
            break;
        }
    }
    $logoSrc = $logoDataUri ?: 'https://bicap.shop/images/bicap-logo-popup.png';

    $statoLabels = [
        'nuovo' => $isEn ? 'New' : 'Nuovo',
        'in_lavorazione' => $isEn ? 'Processing' : 'In Lavorazione',
        'spedito' => $isEn ? 'Shipped' : 'Spedito',
        'consegnato' => $isEn ? 'Delivered' : 'Consegnato',
        'annullato' => $isEn ? 'Cancelled' : 'Annullato',
    ];
    $pagamentoLabels = [
        'attesa' => $isEn ? 'Pending' : 'In Attesa',
        'pagato' => $isEn ? 'Paid' : 'Pagato',
        'rimborsato' => $isEn ? 'Refunded' : 'Rimborsato',
        'fallito' => $isEn ? 'Failed' : 'Fallito',
    ];

    $bonificoIntestazione = \App\Models\Setting::where('key', 'bonifico_intestazione')->value('value');
    $bonificoBanca = \App\Models\Setting::where('key', 'bonifico_banca')->value('value');
    $bonificoIban = \App\Models\Setting::where('key', 'bonifico_iban')->value('value');
@endphp
<!DOCTYPE html>
<html lang="{{ $isEn ? 'en' : 'it' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $isEn ? 'Shop Order #' . $ordine->numero_ordine : 'Ordine Shop #' . $ordine->numero_ordine }} - BICAP</title>
    <link href="https://fonts.googleapis.com/css?family=Quicksand:400,600,700" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px 16px 48px;
            background-color: #f3f4f6;
            font-family: 'Quicksand', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            font-size: 14px;
            color: #000000;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .action-bar {
            max-width: 780px;
            margin: 0 auto 20px;
            background: #0f172a;
            color: #ffffff;
            padding: 14px 18px;
            border-radius: 16px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .action-bar-title {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .action-bar-title h1 {
            margin: 0;
            font-size: 13px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #Fedb00;
        }
        .action-bar-title p {
            margin: 2px 0 0;
            font-size: 11.5px;
            color: #cbd5e1;
        }
        .action-bar-buttons {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .lang-switch {
            display: inline-flex;
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 10px;
            padding: 2px;
        }
        .lang-switch a {
            padding: 5px 10px;
            font-size: 11px;
            font-weight: 700;
            text-decoration: none;
            border-radius: 8px;
            color: #cbd5e1;
        }
        .lang-switch a.active {
            background: #Fedb00;
            color: #0f172a;
        }
        .btn-print {
            background: #Fedb00;
            color: #0f172a;
            border: none;
            font-family: inherit;
            font-weight: 700;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 9px 18px;
            border-radius: 10px;
            cursor: pointer;
        }
        .btn-print:hover { background: #fde047; }
        .btn-close {
            background: #334155;
            color: #ffffff;
            border: none;
            font-family: inherit;
            font-weight: 700;
            font-size: 12px;
            padding: 9px 14px;
            border-radius: 10px;
            cursor: pointer;
        }
        .btn-close:hover { background: #475569; }

        .paper {
            max-width: 780px;
            margin: 0 auto;
            background: #ffffff;
            border-radius: 18px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.07);
            border: 1px solid #e5e7eb;
            padding: 36px 42px;
        }
        .header-center {
            text-align: center;
        }
        .logo-wrap {
            display: inline-block;
            background: #000000;
            padding: 12px 22px;
            border-radius: 12px;
            margin-bottom: 14px;
        }
        .logo-wrap img {
            height: 44px;
            width: auto;
            display: block;
        }
        .yellow-hr {
            border: none;
            border-top: 2px solid #Fedb00;
            width: 100%;
            margin: 14px 0;
        }
        .dashed-hr {
            border: none;
            border-top: 1px dashed #dfdfdf;
            margin: 10px 0;
        }
        .section-title {
            color: #d4a900;
            margin: 0 0 6px 0;
            font-size: 15px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        .badge-row {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 10px;
        }
        .badge {
            display: inline-block;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 4px 11px;
            border-radius: 999px;
            border: 1px solid #e5e7eb;
            background: #f9fafb;
            color: #111827;
        }
        .badge-green { background: #ecfdf5; color: #065f46; border-color: #a7f3d0; }
        .badge-yellow { background: #fefce8; color: #854d0e; border-color: #fde047; }
        .badge-blue { background: #eff6ff; color: #1e40af; border-color: #bfdbfe; }
        .badge-red { background: #fef2f2; color: #991b1b; border-color: #fecaca; }

        .info-table {
            width: 100%;
            border-collapse: collapse;
            line-height: 1.55;
            font-size: 13.5px;
        }
        .info-table td {
            width: 50%;
            vertical-align: top;
            padding: 8px 12px 8px 0;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            line-height: 1.6;
            font-size: 13.5px;
        }
        .items-table td {
            vertical-align: top;
            padding: 12px 6px;
        }
        .item-row {
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .item-thumb {
            width: 155px;
            max-width: 100%;
            height: auto;
            display: block;
            border-radius: 8px;
            border: 1px solid #f0f0f0;
            padding: 4px;
            background: #ffffff;
        }
        .item-placeholder {
            width: 155px;
            height: 105px;
            background: #f7f7f7;
            border: 1px solid #eeeeee;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #9ca3af;
            font-weight: 700;
            font-size: 13px;
        }
        .totals-box {
            margin: 18px 0 8px;
            text-align: right;
            line-height: 1.7;
            font-size: 14px;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .grand-total {
            font-size: 21px;
            font-weight: 700;
            margin: 10px 0 6px;
            color: #000000;
        }
        .info-card {
            margin: 18px 0;
            padding: 14px 16px;
            border-radius: 8px;
            font-size: 13px;
            line-height: 1.55;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .card-yellow {
            background: #fffdf0;
            border: 1px solid #Fedb00;
        }
        .card-note {
            background: #f9fafb;
            border: 1px solid #e5e7eb;
            border-left: 4px solid #Fedb00;
        }
        .card-shipping {
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-left: 4px solid #16a34a;
        }
        .doc-footer {
            margin-top: 28px;
            padding-top: 14px;
            border-top: 2px solid #Fedb00;
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
            font-size: 11px;
            color: #6b7280;
        }

        @media print {
            .no-print { display: none !important; }
            body { background: #ffffff !important; padding: 0 !important; font-size: 12.5px !important; }
            .paper {
                box-shadow: none !important;
                border: none !important;
                border-radius: 0 !important;
                max-width: 100% !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            @page { margin: 1.2cm; size: A4 portrait; }
        }
    </style>
</head>
<body>

    <!-- Barra Azioni (nascosta in stampa/PDF) -->
    <div class="action-bar no-print">
        <div class="action-bar-title">
            <span style="font-size: 20px;">📄</span>
            <div>
                <h1>{{ $isEn ? 'Shop Order Print Preview' : 'Anteprima Stampa Ordine Shop' }} #{{ $ordine->numero_ordine }}</h1>
                <p>{{ $isEn ? 'Print this document or save it directly as a PDF from your browser.' : 'Puoi stampare questo riepilogo o salvarlo direttamente in PDF dal browser.' }}</p>
            </div>
        </div>
        <div class="action-bar-buttons">
            <div class="lang-switch">
                <a href="{{ route('admin.shop.ordini.pdf', ['ordine' => $ordine, 'locale' => 'it']) }}" class="{{ !$isEn ? 'active' : '' }}">🇮🇹 IT</a>
                <a href="{{ route('admin.shop.ordini.pdf', ['ordine' => $ordine, 'locale' => 'en']) }}" class="{{ $isEn ? 'active' : '' }}">🇬🇧 EN</a>
            </div>
            <button type="button" onclick="window.print()" class="btn-print">
                🖨️ {{ $isEn ? 'Print / Save PDF' : 'Stampa / Salva PDF' }}
            </button>
            <button type="button" onclick="if (window.opener) { window.close(); } else { window.history.back(); }" class="btn-close">
                {{ $isEn ? 'Close' : 'Chiudi' }}
            </button>
        </div>
    </div>

    <!-- Documento Stampabile stile Email Ordine BICAP -->
    <div class="paper">
        <div class="header-center">
            <div class="logo-wrap">
                <img src="{{ $logoSrc }}" alt="BICAP">
            </div>
            <div style="font-size: 11px; color: #6b7280; font-weight: 600; margin-bottom: 8px;">
                Calzaturificio 5Bi S.r.l. &bull; BICAP Official Shop
            </div>

            <hr class="yellow-hr">

            <div style="font-size: 15px; margin-top: 12px;">
                {{ $isEn ? 'Customer:' : 'Cliente:' }} <strong>{{ $customerName }}</strong>
            </div>
            <h2 style="font-size: 22px; font-weight: 700; margin: 6px 0 6px; color: #000000;">
                {{ $isEn ? 'Order Summary' : 'Riepilogo Ordine' }} #{{ $ordine->numero_ordine }}
            </h2>

            <div class="badge-row">
                <span class="badge {{ $ordine->stato === 'spedito' ? 'badge-green' : ($ordine->stato === 'annullato' ? 'badge-red' : ($ordine->stato === 'in_lavorazione' ? 'badge-blue' : 'badge-yellow')) }}">
                    {{ $isEn ? 'Order Status:' : 'Stato Ordine:' }} {{ $statoLabels[$ordine->stato] ?? ucfirst($ordine->stato) }}
                </span>
                <span class="badge {{ $ordine->stato_pagamento === 'pagato' ? 'badge-green' : ($ordine->stato_pagamento === 'attesa' ? 'badge-yellow' : 'badge-blue') }}">
                    {{ $isEn ? 'Payment:' : 'Pagamento:' }} {{ $pagamentoLabels[$ordine->stato_pagamento] ?? ucfirst($ordine->stato_pagamento) }}
                </span>
            </div>

            <hr class="yellow-hr" style="margin-top: 16px;">
        </div>

        <!-- Numero Ordine, Data, Spedizione e Fatturazione -->
        <table class="info-table">
            <tr>
                <td>
                    <h3 class="section-title">{{ $isEn ? 'Order Number' : 'Ordine Numero' }}</h3>
                    <strong style="font-size: 15px;">#{{ $ordine->numero_ordine }}</strong>
                </td>
                <td>
                    <h3 class="section-title">{{ $isEn ? 'Order Date' : 'Data Ordine' }}</h3>
                    <strong>{{ $ordine->created_at ? $ordine->created_at->format('d/m/Y') : date('d/m/Y') }}</strong>
                    &nbsp;{{ $ordine->created_at ? $ordine->created_at->format('H:i') : date('H:i') }}
                </td>
            </tr>
            <tr>
                <td style="padding-top: 12px;">
                    <h3 class="section-title">{{ $isEn ? 'Shipping Address' : 'Indirizzo Spedizione' }}</h3>
                    <strong>{{ $ordine->spedizione_nome }}</strong><br>
                    {{ $ordine->spedizione_indirizzo }}<br>
                    {{ $ordine->spedizione_cap }}&nbsp;{{ $ordine->spedizione_citta }}@if($ordine->spedizione_provincia)&nbsp;({{ $ordine->spedizione_provincia }})@endif&nbsp;-&nbsp;{{ $ordine->spedizione_nazione ?: 'Italia' }}<br>
                    @if(!empty($ordine->customer?->telefono) || !empty($ordine->customer?->cellulare))
                        {{ $isEn ? 'Phone:' : 'Tel:' }} {{ $ordine->customer->telefono ?? $ordine->customer->cellulare }}<br>
                    @endif
                    @if(!empty($ordine->customer?->email))
                        {{ $ordine->customer->email }}
                    @endif
                </td>
                <td style="padding-top: 12px;">
                    <h3 class="section-title">{{ $isEn ? 'Billing Address' : 'Indirizzo di Fatturazione' }}</h3>
                    @if(!empty($ordine->customer?->ragione_sociale))
                        <strong>{{ $ordine->customer->ragione_sociale }}</strong><br>
                    @else
                        <strong>{{ trim(($ordine->customer?->nome ?? $ordine->spedizione_nome) . ' ' . ($ordine->customer?->cognome ?? '')) }}</strong><br>
                    @endif
                    {{ $ordine->customer?->indirizzo ?? $ordine->spedizione_indirizzo }}<br>
                    {{ $ordine->customer?->cap ?? $ordine->spedizione_cap }}&nbsp;{{ $ordine->customer?->citta ?? $ordine->spedizione_citta }}@if($ordine->customer?->provincia ?? $ordine->spedizione_provincia)&nbsp;({{ $ordine->customer?->provincia ?? $ordine->spedizione_provincia }})@endif&nbsp;-&nbsp;{{ $ordine->customer?->nazione ?? ($ordine->spedizione_nazione ?: 'Italia') }}<br>
                    @if(!empty($ordine->customer?->partita_iva))
                        {{ $isEn ? 'VAT:' : 'P.IVA:' }} {{ $ordine->customer->partita_iva }}<br>
                    @endif
                    @if(!empty($ordine->customer?->codice_fiscale))
                        {{ $isEn ? 'Tax Code:' : 'C.F.:' }} {{ $ordine->customer->codice_fiscale }}<br>
                    @endif
                    @if(!empty($ordine->customer?->sdi))
                        SDI: {{ $ordine->customer->sdi }}<br>
                    @endif
                    @if(!empty($ordine->customer?->pec))
                        PEC: {{ $ordine->customer->pec }}<br>
                    @endif
                </td>
            </tr>
        </table>

        <hr class="yellow-hr">
        <h3 class="section-title" style="margin: 4px 0;">
            {{ $isEn ? 'Ordered Items' : 'Articoli Ordinati' }}
            <span style="color: #6b7280; font-size: 12px; font-weight: 600;">({{ $ordine->items->sum('quantita') }} {{ $isEn ? 'pcs' : 'pz' }})</span>
        </h3>
        <hr class="yellow-hr">

        <!-- Elenco Articoli -->
        <table class="items-table">
            @foreach($ordine->items as $item)
                <tr class="item-row">
                    <td style="width: 32%; padding-right: 16px;">
                        @if($item->image)
                            <img src="{{ $item->image }}" alt="{{ $item->nome_prodotto }}" class="item-thumb">
                        @else
                            <div class="item-placeholder">BICAP</div>
                        @endif
                    </td>
                    <td style="width: 68%;">
                        <div style="font-size: 15px; font-weight: 700; margin-bottom: 4px;">{{ $item->nome_prodotto }}</div>
                        @if(!empty($item->sku))
                            <strong>{{ $isEn ? 'Code:' : 'Codice:' }}</strong> {{ $item->sku }}<br>
                        @endif
                        @if(!empty($item->taglia))
                            <strong>{{ $isEn ? 'Size:' : 'Taglia:' }}</strong> {{ $item->taglia }}<br>
                        @endif
                        @if(!empty($item->colore))
                            <strong>{{ $isEn ? 'Color:' : 'Colore:' }}</strong> {{ $item->colore }}<br>
                        @endif
                        <strong>{{ $isEn ? 'Quantity:' : 'Quantità:' }}</strong> {{ $item->quantita }}<br>
                        <strong>{{ $isEn ? 'Unit Price:' : 'Prezzo:' }}</strong> &euro; {{ number_format($item->prezzo_unitario, 2, ',', '.') }}<br>
                        <strong>{{ $isEn ? 'Subtotal:' : 'Subtotale:' }}</strong> &euro; {{ number_format($item->subtotale ?: ($item->prezzo_unitario * $item->quantita), 2, ',', '.') }}
                    </td>
                </tr>
                @if(!$loop->last)
                    <tr>
                        <td colspan="2" style="padding: 2px 0;">
                            <hr class="dashed-hr">
                        </td>
                    </tr>
                @endif
            @endforeach
        </table>

        <hr class="yellow-hr">

        <!-- Riepilogo Importi -->
        <div class="totals-box">
            <div>
                <strong>{{ $isEn ? 'Items total:' : 'Totale articoli:' }}</strong>
                &euro; {{ number_format($ordine->totale_imponibile, 2, ',', '.') }}
            </div>
            @if(!empty($ordine->totale_sconto) && $ordine->totale_sconto > 0)
                <div style="color: #047857;">
                    <strong>{{ $isEn ? 'Coupon discount' : 'Sconto coupon' }}{{ !empty($ordine->coupon_codice) ? ' (' . $ordine->coupon_codice . ')' : '' }}:</strong>
                    - &euro; {{ number_format($ordine->totale_sconto, 2, ',', '.') }}
                </div>
            @endif
            <div>
                <strong>{{ $isEn ? 'Shipping:' : 'Spedizione:' }}</strong>
                @if($ordine->costo_spedizione > 0)
                    &euro; {{ number_format($ordine->costo_spedizione, 2, ',', '.') }}
                @else
                    {{ $isEn ? 'Free' : 'Gratis' }}
                @endif
            </div>
            @if($ordine->metodo_pagamento === 'contrassegno')
                <div>
                    <strong>{{ $isEn ? 'Cash on delivery:' : 'Contrassegno:' }}</strong>
                    &euro; {{ number_format($ordine->costo_contrassegno > 0 ? $ordine->costo_contrassegno : 10, 2, ',', '.') }}
                </div>
            @endif

            <div class="grand-total">
                {{ $isEn ? 'Total VAT included:' : 'Totale IVA inclusa:' }}
                &euro; {{ number_format($ordine->totale_ordine, 2, ',', '.') }}
            </div>

            <div style="font-size: 13.5px; color: #374151;">
                <strong>{{ $isEn ? 'Payment method:' : 'Modalità di pagamento:' }}</strong>
                @if($ordine->metodo_pagamento === 'contrassegno')
                    {{ $isEn ? 'Cash on Delivery' : 'Contrassegno' }}
                @elseif($ordine->metodo_pagamento === 'bonifico')
                    {{ $isEn ? 'Bank Transfer' : 'Bonifico Bancario' }}
                @elseif($ordine->metodo_pagamento === 'stripe')
                    {{ $isEn ? 'Credit Card (Stripe)' : 'Carta di Credito (Stripe)' }}
                @elseif($ordine->metodo_pagamento === 'paypal')
                    PayPal
                @else
                    {{ ucfirst($ordine->metodo_pagamento) }}
                @endif
            </div>
        </div>

        <!-- Coordinate Bonifico (se bonifico) -->
        @if($ordine->metodo_pagamento === 'bonifico' && ($bonificoIntestazione || $bonificoBanca || $bonificoIban))
            <div class="info-card card-yellow">
                <div style="font-weight: 700; font-size: 14px; margin-bottom: 6px;">
                    {{ $isEn ? 'Bank Details for Payment' : 'Coordinate Bancarie per il Pagamento' }}
                </div>
                <div><strong>{{ $isEn ? 'Reference:' : 'Causale:' }}</strong> {{ $isEn ? 'Order Number #' : 'Numero Ordine #' }}{{ $ordine->numero_ordine }}</div>
                @if($bonificoIntestazione)
                    <div><strong>{{ $isEn ? 'Beneficiary:' : 'Intestato a:' }}</strong> {{ $bonificoIntestazione }}</div>
                @endif
                @if($bonificoBanca)
                    <div><strong>{{ $isEn ? 'Bank:' : 'Banca:' }}</strong> {{ $bonificoBanca }}</div>
                @endif
                @if($bonificoIban)
                    <div><strong>IBAN:</strong> <span style="font-family: monospace; font-size: 14px;">{{ $bonificoIban }}</span></div>
                @endif
            </div>
        @endif

        <!-- Spedizione & Tracking (se presenti) -->
        @if(!empty($ordine->corriere) || !empty($ordine->tracking_number))
            <div class="info-card card-shipping">
                <div style="font-weight: 700; font-size: 14px; color: #166534; margin-bottom: 4px;">
                    🚚 {{ $isEn ? 'Shipping & Tracking Details' : 'Dettagli Spedizione e Tracking' }}
                </div>
                @if($ordine->corriere)
                    <div><strong>{{ $isEn ? 'Courier:' : 'Corriere:' }}</strong> {{ $ordine->corriere }}</div>
                @endif
                @if($ordine->tracking_number)
                    <div><strong>{{ $isEn ? 'Tracking Code:' : 'Codice Tracking:' }}</strong> <span style="font-family: monospace;">{{ $ordine->tracking_number }}</span></div>
                @endif
                @if($ordine->spedito_il)
                    <div><strong>{{ $isEn ? 'Shipped on:' : 'Data Spedizione:' }}</strong> {{ $ordine->spedito_il->format('d/m/Y H:i') }}</div>
                @endif
            </div>
        @endif

        <!-- Note Cliente -->
        @if(!empty($ordine->note_cliente))
            <div class="info-card card-note">
                <strong>{{ $isEn ? 'Order Notes:' : "Note dell'ordine:" }}</strong><br>
                {!! nl2br(e($ordine->note_cliente)) !!}
            </div>
        @endif

        <!-- Footer -->
        <div class="doc-footer">
            <span>{{ $isEn ? 'Generated on' : 'Documento generato il' }} {{ now()->format('d/m/Y H:i') }} &bull; BICAP Official Shop</span>
            <span>Calzaturificio 5Bi S.r.l. - Barletta (BT) Italy - www.bicap.it</span>
        </div>
    </div>
</body>
</html>
