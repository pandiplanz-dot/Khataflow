@php
    $money = fn ($v) => number_format((float) $v, 2);
    // Indian digit grouping: 1,23,456.00
    $inr = function ($v) {
        $v = number_format((float) $v, 2, '.', '');
        [$whole, $dec] = explode('.', $v);
        $neg = str_starts_with($whole, '-');
        $whole = ltrim($whole, '-');
        if (strlen($whole) > 3) {
            $last3 = substr($whole, -3);
            $rest = substr($whole, 0, -3);
            $whole = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last3;
        }
        return ($neg ? '-' : '').$whole.'.'.$dec;
    };
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%';
    $inter = $doc->is_inter_state;
    $tax = $doc->charges_tax;
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $number }}</title>
    <style>
        @page { margin: 28px 32px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5px; color: #1f2937; }
        table { border-collapse: collapse; width: 100%; }
        .muted { color: #6b7280; }
        .right { text-align: right; }
        .title { font-size: 18px; font-weight: bold; letter-spacing: 1px; color: #111827; }
        .company-name { font-size: 14px; font-weight: bold; }
        .box td { vertical-align: top; padding: 6px 8px; border: 1px solid #d1d5db; }
        .label { font-size: 8px; text-transform: uppercase; color: #6b7280; letter-spacing: .5px; }
        .lines th { background: #f3f4f6; font-size: 8px; text-transform: uppercase; color: #374151; padding: 6px 5px; border: 1px solid #d1d5db; }
        .lines td { padding: 6px 5px; border: 1px solid #e5e7eb; vertical-align: top; }
        .totals td { padding: 4px 8px; }
        .grand td { font-weight: bold; font-size: 11px; border-top: 1px solid #9ca3af; }
        .small { font-size: 8.5px; }
    </style>
</head>
<body>
    <table>
        <tr>
            <td style="width: 60%; vertical-align: top;">
                @if ($logo)<img src="{{ $logo }}" style="max-height: 55px; max-width: 160px; margin-bottom: 6px;"><br>@endif
                <span class="company-name">{{ $company->legal_name ?: $company->name }}</span><br>
                @foreach ($company->addressLines() as $line){{ $line }}<br>@endforeach
                @if ($company->gstin)GSTIN: <strong>{{ $company->gstin }}</strong><br>@endif
                @if ($company->phone)Phone: {{ $company->phone }} @endif
                @if ($company->email) &nbsp; {{ $company->email }}@endif
            </td>
            <td class="right" style="vertical-align: top;">
                <div class="title">{{ $title }}</div>
                <div style="margin-top: 4px;"># <strong>{{ $number }}</strong></div>
                @foreach ($subtitles as $subtitle)<div class="small muted" style="margin-top: 2px;">{{ $subtitle }}</div>@endforeach
                @if ($stamp)<div style="margin-top: 6px; color: #b91c1c; font-weight: bold;">{{ $stamp }}</div>@endif
            </td>
        </tr>
    </table>

    <table class="box" style="margin-top: 14px;">
        <tr>
            <td style="width: 34%;">
                <div class="label">Bill to</div>
                <strong>{{ $doc->customer_name }}</strong><br>
                {!! nl2br(e($doc->billing_address)) !!}
                @if ($doc->customer_gstin)<br>GSTIN: {{ $doc->customer_gstin }}@endif
            </td>
            <td style="width: 33%;">
                <div class="label">Ship to</div>
                {!! nl2br(e($doc->shipping_address ?: $doc->billing_address)) !!}
            </td>
            <td>
                <table>
                    @foreach ($dates as $label => $date)
                        <tr><td style="border: 0; padding: 1px 0;" class="muted">{{ $label }}</td><td style="border: 0; padding: 1px 0;" class="right">{{ $date->format('d M Y') }}</td></tr>
                    @endforeach
                    <tr><td style="border: 0; padding: 1px 0;" class="muted">Place of supply</td><td style="border: 0; padding: 1px 0;" class="right">{{ $doc->placeOfSupply ? $doc->placeOfSupply->name.' ('.$doc->placeOfSupply->gst_code.')' : 'Outside India' }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="lines" style="margin-top: 14px;">
        <thead>
            <tr>
                <th style="width: 18px;">#</th>
                <th style="text-align: left;">Item &amp; description</th>
                <th>HSN/SAC</th>
                <th class="right">Qty</th>
                <th class="right">Rate</th>
                <th class="right">Disc.</th>
                <th class="right">Taxable</th>
                @if ($tax)
                    @if ($inter)
                        <th class="right">IGST</th>
                    @else
                        <th class="right">CGST</th>
                        <th class="right">SGST</th>
                    @endif
                @endif
                <th class="right">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($doc->items as $i => $line)
                @php $lineTax = (float) $line->cgst_amount + (float) $line->sgst_amount + (float) $line->igst_amount; @endphp
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td><strong>{{ $line->name }}</strong>@if ($line->description)<br><span class="muted small">{!! nl2br(e($line->description)) !!}</span>@endif</td>
                    <td style="text-align: center;">{{ $line->hsn_sac ?? '-' }}</td>
                    <td class="right">{{ rtrim(rtrim(number_format((float) $line->quantity, 3), '0'), '.') }}@if ($line->unit)<br><span class="muted small">{{ $line->unit }}</span>@endif</td>
                    <td class="right">{{ $inr($line->rate) }}</td>
                    <td class="right">{{ (float) $line->discount_percent ? $pct($line->discount_percent) : '-' }}</td>
                    <td class="right">{{ $inr($line->taxable_amount) }}</td>
                    @if ($tax)
                        @if ($line->tax_preference !== 'taxable')
                            <td class="right muted small" colspan="{{ $inter ? 1 : 2 }}">{{ config('khataflow.tax_preferences')[$line->tax_preference] }}</td>
                        @elseif ($inter)
                            <td class="right">{{ $inr($line->igst_amount) }}<br><span class="muted small">{{ $pct($line->tax_rate) }}</span></td>
                        @else
                            <td class="right">{{ $inr($line->cgst_amount) }}<br><span class="muted small">{{ $pct($line->tax_rate / 2) }}</span></td>
                            <td class="right">{{ $inr($line->sgst_amount) }}<br><span class="muted small">{{ $pct($line->tax_rate / 2) }}</span></td>
                        @endif
                    @endif
                    <td class="right">{{ $inr((float) $line->taxable_amount + $lineTax) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table style="margin-top: 10px;">
        <tr>
            <td style="width: 55%; vertical-align: top; padding-right: 16px;">
                <div class="label">Total in words</div>
                <div style="margin-bottom: 10px;"><strong>{{ $amountInWords }}</strong></div>

                @if ($showBank && ($company->bank_account_number || $company->upi_id))
                    <div class="label">Bank details</div>
                    <div style="margin-bottom: 10px;">
                        @if ($company->bank_account_name)Account name: {{ $company->bank_account_name }}<br>@endif
                        @if ($company->bank_name)Bank: {{ $company->bank_name }}<br>@endif
                        @if ($company->bank_account_number)Account no: {{ $company->bank_account_number }}<br>@endif
                        @if ($company->bank_ifsc)IFSC: {{ $company->bank_ifsc }}<br>@endif
                        @if ($company->upi_id)UPI: {{ $company->upi_id }}@endif
                    </div>
                @endif

                @if ($doc->customer_notes)
                    <div class="label">Notes</div>
                    <div style="margin-bottom: 10px;">{!! nl2br(e($doc->customer_notes)) !!}</div>
                @endif
            </td>
            <td style="vertical-align: top;">
                <table class="totals">
                    <tr><td>Sub total</td><td class="right">{{ $inr($doc->subtotal) }}</td></tr>
                    @if ($tax)
                        @if ($inter)
                            <tr><td>IGST</td><td class="right">{{ $inr($doc->igst_total) }}</td></tr>
                        @else
                            <tr><td>CGST</td><td class="right">{{ $inr($doc->cgst_total) }}</td></tr>
                            <tr><td>SGST</td><td class="right">{{ $inr($doc->sgst_total) }}</td></tr>
                        @endif
                    @endif
                    @if ((float) $doc->round_off)
                        <tr><td>Round off</td><td class="right">{{ $inr($doc->round_off) }}</td></tr>
                    @endif
                    <tr class="grand"><td>Total</td><td class="right">₹ {{ $inr($doc->total) }}</td></tr>
                    @foreach ($deductions as $label => $amount)
                        <tr><td>{{ $label }}</td><td class="right">(-) {{ $inr($amount) }}</td></tr>
                    @endforeach
                    @if ($deductions)
                        <tr class="grand"><td>Balance due</td><td class="right">₹ {{ $inr($doc->balance_due) }}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    @if ($doc->terms)
        <div style="margin-top: 14px;">
            <div class="label">Terms &amp; conditions</div>
            <div class="small">{!! nl2br(e($doc->terms)) !!}</div>
        </div>
    @endif

    <table style="margin-top: 36px;">
        <tr>
            <td class="muted small" style="vertical-align: bottom;">
                @if (! $tax)Composition/unregistered supplier: not eligible to collect tax on supplies.@endif
                @if ($tax && in_array($doc->customer_gst_treatment, ['registered', 'sez', 'composition'])) Tax is not payable on reverse charge basis. @endif
            </td>
            <td class="right" style="width: 40%;">
                For {{ $company->legal_name ?: $company->name }}<br><br><br><br>
                Authorised signatory
            </td>
        </tr>
    </table>
</body>
</html>
