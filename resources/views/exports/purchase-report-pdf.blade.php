<!DOCTYPE html>
<html lang="id">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ $title }}</title>
    <style>
        @page { margin: 28px 24px 40px; }
        body { font-family: sans-serif; font-size: 8px; color: #000; }
        h1 { font-size: 13px; margin: 0 0 3px; }
        .meta { margin-bottom: 8px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        th { border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 2px 3px; text-align: left; }
        td { padding: 1px 3px; vertical-align: top; }
        .r { text-align: right; }
        .bon { font-weight: bold; margin-bottom: 1px; }
        .sum td { border-top: 1px solid #999; font-weight: bold; }
        .printed { position: fixed; bottom: -26px; left: 0; font-size: 7px; }
    </style>
</head>
<body>
@php $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ','); @endphp
<div class="printed">Dicetak {{ $printedAt }} oleh {{ $printedBy }}</div>
<h1>{{ $title }}</h1>
<div class="meta">
    @foreach($used as $label => $value){{ $label }}: {{ $value }}@if(! $loop->last) | @endif @endforeach
</div>

@if($tab === 'detail')
    @foreach($bons as $b)
        <div class="bon">{{ $b['number'] }}@if($b['faktur'] !== '') (Faktur {{ $b['faktur'] }})@endif &nbsp; {{ $b['date'] }} &nbsp; {{ $b['entity'] }} &nbsp; {{ $b['supplier'] }}</div>
        <table>
            <thead>
                <tr><th style="width:4%">No</th><th style="width:15%">Kode Item</th><th style="width:33%">Nama Item</th><th class="r" style="width:7%">Jml</th><th style="width:7%">Satuan</th><th class="r" style="width:12%">Harga</th><th style="width:9%">Pot %</th><th class="r" style="width:13%">Total</th></tr>
            </thead>
            <tbody>
                @foreach($b['items'] as $i)
                    <tr><td>{{ $i['no'] }}</td><td>{{ $i['barcode'] }}</td><td>{{ $i['name'] }}</td><td class="r">{{ $num($i['qty']) }}</td><td>{{ $i['unit'] }}</td><td class="r">{{ $num($i['price']) }}</td><td>{{ $i['disc'] }}</td><td class="r">{{ $num($i['total']) }}</td></tr>
                @endforeach
                <tr class="sum"><td colspan="3" class="r">Subtotal</td><td class="r">{{ $num($b['qty']) }}</td><td colspan="3"></td><td class="r">{{ $num($b['value']) }}</td></tr>
                <tr><td colspan="8" class="r">Pot: {{ $num($b['pot']) }} &nbsp; Pajak{{ $b['include'] ? ' (termasuk harga)' : '' }}: {{ $num($b['pajak']) }} &nbsp; Biaya: {{ $num($b['biaya']) }} &nbsp; <b>Total Akhir: {{ $num($b['total']) }}</b></td></tr>
            </tbody>
        </table>
    @endforeach
    <table><tr class="sum"><td>TOTAL KESELURUHAN ({{ $totals['trx'] }} bon)</td><td class="r">Jml: {{ $num($totals['qty']) }} &nbsp; Pot: {{ $num($totals['pot']) }} &nbsp; Pajak: {{ $num($totals['pajak']) }} &nbsp; Biaya: {{ $num($totals['biaya']) }} &nbsp; Total Akhir: {{ $num($totals['total']) }}</td></tr></table>
@else
    <table>
        <thead><tr>@foreach($columns as $key => $label)<th class="{{ $key === 'name' ? '' : 'r' }}">{{ $label }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach($rows as $row)
                <tr>@foreach($columns as $key => $label)<td class="{{ $key === 'name' ? '' : 'r' }}">{{ $key === 'name' ? $row[$key] : $num($row[$key]) }}</td>@endforeach</tr>
            @endforeach
            <tr class="sum">@foreach($columns as $key => $label)<td class="{{ $key === 'name' ? '' : 'r' }}">{{ $key === 'name' ? 'TOTAL KESELURUHAN' : $num($totals[$key]) }}</td>@endforeach</tr>
        </tbody>
    </table>
    @if($tab === 'harian')<div>Tunai = pembayaran supplier bertanggal sama dengan atau sebelum tanggal faktur; Kredit = sisanya.</div>@endif
@endif
<div>Retur ke supplier tidak mengurangi angka di laporan ini.</div>
</body>
</html>
