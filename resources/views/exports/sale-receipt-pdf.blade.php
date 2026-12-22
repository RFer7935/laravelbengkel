@php
    // K133: padanan pratinjau Nota POS (buildSaleReceiptHtml) untuk PDF; tanpa HPP/batch.
    $rp = fn ($v) => 'Rp' . number_format((float) $v, 0, ',', '.');
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
    $payLabels = ['cash' => 'Tunai', 'qris' => 'QRIS', 'debit' => 'Debit', 'kredit' => 'Kredit'];
    $bonLabels = ['lunas' => 'Lunas', 'dp' => 'DP / Kurang Bayar', 'hutang' => 'Hutang', 'pending' => 'Pending'];
    $splits = collect($sale->split_payments ?? [])->filter(fn ($s) => (float) ($s['amount'] ?? 0) > 0)->values();
    $head = array_values(array_filter([$cfg['shop_name'], $cfg['address'], $cfg['phone'] ? 'Telp: ' . $cfg['phone'] : '', $cfg['line1'], $cfg['line2']]));

    $groupTotals = [];
    foreach ($sale->items as $it) {
        if ($it->bundle_group) {
            $groupTotals[$it->bundle_group] = ($groupTotals[$it->bundle_group] ?? 0) + (float) $it->subtotal;
        }
    }
    $rows = [];
    $seen = [];
    foreach ($sale->items as $it) {
        if ($it->bundle_group && ! isset($seen[$it->bundle_group])) {
            $seen[$it->bundle_group] = true;
            $bq = (float) ($it->bundle_qty ?: 1);
            $rows[] = ['head' => true, 'name' => $it->bundle_name ?: 'Paket Bundling', 'qty' => $qty($bq) . ' paket', 'price' => $groupTotals[$it->bundle_group] / $bq, 'total' => $groupTotals[$it->bundle_group], 'pickup' => null];
        }
        $unit = $it->unit_name && (float) $it->unit_factor > 1;
        $rows[] = [
            'head' => false, 'indent' => (bool) $it->bundle_group,
            'barcode' => $it->product?->barcodes->first()?->barcode,
            'name' => $it->custom_print_name ?: ($it->product?->name ?? 'Produk'),
            'qty' => $qty($unit ? $it->display_quantity : $it->quantity) . ($unit ? ' ' . strtoupper($it->unit_name) : ''),
            'price' => $unit ? $it->display_unit_price : $it->unit_price,
            'discount' => (float) $it->discount_amount,
            'total' => (float) $it->subtotal,
            'pickup' => $it->pickup_date?->format('Y-m-d'),
        ];
    }
    $lastPickup = null;
    $n = 0;
    $isOpen = $sale->bon_status && $sale->bon_status !== 'lunas';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Nota {{ $sale->invoice_number }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #111; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; border-bottom: 1px solid #94a3b8; padding: 3px 4px; }
        td { padding: 3px 4px; border-bottom: 1px dashed #cbd5e1; vertical-align: top; }
        .r { text-align: right; }
        .c { text-align: center; }
        .plain td { border-bottom: 0; padding: 1px 0; }
        hr { border: 0; border-top: 1px dashed #000; margin: 8px 0; }
    </style>
</head>
<body>
    <div class="c">
        @foreach ($head as $i => $line)
            @if ($i === 0)<div style="font-size:15px;font-weight:bold">{{ $line }}</div>@else<div>{{ $line }}</div>@endif
        @endforeach
        <div>{{ $sale->invoice_number ?: $sale->id }}</div>
        <div>{{ \App\Support\Tanggal::fmtJam($sale->created_at) }}</div>
        <div>{{ $sale->cashier?->name ?? '-' }}</div>
    </div>
    <hr>
    <table class="plain">
        <tr><td><b>Pelanggan:</b> {{ $sale->customer_name ?: ($sale->customer?->name ?? 'Umum') }}</td></tr>
        @if ($sale->customer_phone)<tr><td><b>Telp:</b> {{ $sale->customer_phone }}</td></tr>@endif
        <tr><td><b>Plat:</b> {{ $sale->plate_number ?: '-' }}</td></tr>
        @if ($sale->motorcycle_type)<tr><td><b>Motor:</b> {{ $sale->motorcycle_type }}</td></tr>@endif
    </table>
    <hr>
    <table>
        <thead><tr><th>No</th><th>Barcode</th><th>Nama barang</th><th class="r">QTY</th><th class="r">Harga Satuan</th><th class="r">Total</th></tr></thead>
        <tbody>
        @foreach ($rows as $r)
            @if (! $r['head'] && $r['pickup'] && $r['pickup'] !== $lastPickup)
                @php $lastPickup = $r['pickup']; @endphp
                <tr><td colspan="6" style="background:#f0f9ff;font-weight:bold;font-size:9px">Ambil: {{ \App\Support\Tanggal::fmt($r['pickup']) }}</td></tr>
            @endif
            @if ($r['head'])
                <tr style="background:#ecfdf5"><td>{{ ++$n }}</td><td></td><td><b>{{ $r['name'] }}</b><br><span style="font-size:8px;color:#047857">PAKET BUNDLING</span></td><td class="r">{{ $r['qty'] }}</td><td class="r">{{ $rp($r['price']) }}</td><td class="r"><b>{{ $rp($r['total']) }}</b></td></tr>
            @else
                <tr>
                    <td>{{ $r['indent'] ? '' : ++$n }}</td>
                    <td style="font-family:monospace">{{ $r['barcode'] ?: '-' }}</td>
                    <td>{{ $r['indent'] ? '- ' : '' }}{{ $r['name'] }}</td>
                    <td class="r">{{ $r['qty'] }}</td>
                    <td class="r">{{ $rp($r['price']) }}</td>
                    <td class="r"><b>{{ $rp($r['total']) }}</b>@if ($r['discount'] > 0)<br><span style="font-size:8px;color:#e11d48">Disc: -{{ $rp($r['discount']) }}</span>@endif</td>
                </tr>
            @endif
        @endforeach
        </tbody>
    </table>
    <hr>
    <table class="plain">
        <tr><td>Subtotal</td><td class="r">{{ $rp($sale->subtotal) }}</td></tr>
        @if ($sale->discount_amount > 0)<tr><td>Diskon</td><td class="r">-{{ $rp($sale->discount_amount) }}</td></tr>@endif
        @if ((float) $sale->tax_amount > 0)<tr><td>{{ ['include' => 'PPN Include', 'exclude' => 'PPN Exclude'][$sale->tax_mode] ?? 'PPN' }} ({{ (float) ($sale->tax_rate ?: 11) }}%):</td><td class="r">{{ $rp($sale->tax_amount) }}</td></tr>@elseif ($sale->priceIncludesPpn())<tr><td colspan="2">Harga sudah termasuk PPN</td></tr>@endif
        <tr><td><b>TOTAL</b></td><td class="r"><b>{{ $rp($sale->grand_total) }}</b></td></tr>
        @if ($sale->service_fee > 0)<tr><td>Biaya Jasa ({{ $sale->service_name ?: 'Pasang' }})</td><td class="r">{{ $rp($sale->service_fee) }}</td></tr>@endif
        @if ($splits->count() >= 2)
            @foreach ($splits as $s)<tr><td>{{ $payLabels[$s['method']] ?? $s['method'] }}</td><td class="r">{{ $rp($s['amount']) }}</td></tr>@endforeach
        @else
            <tr><td>Metode</td><td class="r">{{ $splits->count() === 1 ? ($payLabels[$splits[0]['method']] ?? $splits[0]['method']) : ($payLabels[$sale->payment_method] ?? $sale->payment_method ?? '-') }}</td></tr>
        @endif
        <tr><td>Status Bon</td><td class="r">{{ $bonLabels[$sale->bon_status] ?? 'Lunas' }}</td></tr>
        @if ($isOpen && $sale->due_date)<tr><td>Jatuh Tempo</td><td class="r">{{ \App\Support\Tanggal::fmt($sale->due_date) }}</td></tr>@endif
        @if ($isOpen)
            @php $kurang = $outstanding ?? ((float) $sale->grand_total - (float) $sale->down_payment); @endphp
            <tr><td>Dibayar</td><td class="r">{{ $rp((float) $sale->grand_total - $kurang) }}</td></tr>
            <tr><td>Kurang</td><td class="r"><b>{{ $rp($kurang) }}</b></td></tr>
        @endif
    </table>
    @if (trim((string) $sale->notes) !== '')
        <div style="margin-top:8px"><b>Catatan:</b> {!! nl2br(e(trim($sale->notes))) !!}</div>
    @endif
    @foreach ($sale->returnNotes() as $n) {{-- K162 --}}
        <div style="margin-top:6px">{{ $n['text'] }}</div>
    @endforeach
    @if ($cfg['footer'])<div class="c" style="margin-top:12px;font-size:9px">{{ $cfg['footer'] }}</div>@endif
</body>
</html>
