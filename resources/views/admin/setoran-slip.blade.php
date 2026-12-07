<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setoran Tutup Toko #{{ $s->id }}</title>
    <style>
        body { font-family: 'Plus Jakarta Sans', Arial, sans-serif; color: #1e293b; margin: 0; padding: 24px; }
        .slip { max-width: 520px; margin: 0 auto; border: 1px solid #cbd5e1; border-radius: 12px; padding: 24px; }
        h1 { font-size: 18px; margin: 0 0 4px; text-align: center; }
        .sub { text-align: center; color: #64748b; font-size: 12px; margin-bottom: 18px; }
        table { width: 100%; font-size: 14px; border-collapse: collapse; }
        td { padding: 6px 0; vertical-align: top; }
        td.l { color: #64748b; width: 38%; }
        .amount { font-size: 22px; font-weight: 800; text-align: center; margin: 18px 0; }
        .sign { display: flex; justify-content: space-between; margin-top: 48px; font-size: 12px; text-align: center; }
        .sign div { width: 44%; border-top: 1px solid #94a3b8; padding-top: 6px; }
        .void { text-align: center; color: #be123c; font-weight: 800; margin-bottom: 8px; }
        .noprint { text-align: center; margin-top: 16px; }
        @media print { .noprint { display: none; } .slip { border: none; } }
    </style>
</head>
<body>
    <div class="slip">
        <h1>SETORAN TUTUP TOKO</h1>
        <div class="sub">No. STT/{{ $s->settlement_date->format('Ymd') }}/{{ str_pad($s->id, 3, '0', STR_PAD_LEFT) }}</div>
        @if($s->voided_at)<div class="void">DIBATALKAN</div>@endif
        <table>
            <tr><td class="l">Tanggal</td><td>{{ \App\Support\Tanggal::fmt($s->settlement_date) }}</td></tr>
            <tr><td class="l">Dari</td><td>{{ $s->fromEntity->name }}</td></tr>
            <tr><td class="l">Kepada</td><td><b>{{ $toLabel }}</b></td></tr>
            <tr><td class="l">Dari akun</td><td>{{ $s->cash_account_code === '1-1120' ? 'Transfer bank (1-1120)' : 'Kas tunai (1-1110)' }}</td></tr>
            @if($s->note)<tr><td class="l">Catatan</td><td>{{ $s->note }}</td></tr>@endif
        </table>
        <div class="amount">Rp {{ number_format((float) $s->amount, 0, ',', '.') }}</div>
        <div class="sign">
            <div>Penyetor ({{ $s->user?->name ?? 'Kasir' }})</div>
            <div>Penerima ({{ $toLabel }})</div>
        </div>
        <div class="noprint"><button type="button" onclick="window.print()">Cetak</button></div>
    </div>
    <script>window.addEventListener('load', function () { window.print(); });</script>
</body>
</html>
