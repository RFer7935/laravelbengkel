<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Katalog Produk - {{ $bengkel_name }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 10px;
            color: #1e293b;
            line-height: 1.4;
        }

        .header {
            text-align: center;
            padding: 15px 0;
            border-bottom: 3px solid #13B077;
            margin-bottom: 15px;
        }

        .header h1 {
            font-size: 22px;
            font-weight: 800;
            color: #13B077;
            margin-bottom: 4px;
        }

        .header .subtitle {
            font-size: 11px;
            color: #64748b;
        }

        .header .contact {
            font-size: 9px;
            color: #94a3b8;
            margin-top: 3px;
        }

        .filters-info {
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-radius: 4px;
            padding: 8px 12px;
            margin-bottom: 15px;
            font-size: 9px;
            color: #166534;
        }

        .filters-info strong { color: #15803d; }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
        }

        thead th {
            background: #13B077;
            color: white;
            font-weight: 700;
            font-size: 9px;
            padding: 8px 6px;
            text-align: left;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        thead th:first-child { border-radius: 4px 0 0 0; }
        thead th:last-child { border-radius: 0 4px 0 0; }

        tbody td {
            padding: 6px;
            border-bottom: 1px solid #e2e8f0;
            font-size: 9px;
        }

        tbody tr:nth-child(even) {
            background: #f8fafc;
        }

        tbody tr:hover {
            background: #f0fdf4;
        }

        .text-right { text-align: right; }
        .text-center { text-align: center; }

        .stock-ok { color: #16a34a; font-weight: 600; }
        .stock-low { color: #ea580c; font-weight: 600; }
        .stock-out { color: #dc2626; font-weight: 600; }

        .category-header {
            background: #f1f5f9;
            padding: 6px 10px;
            font-weight: 700;
            font-size: 10px;
            color: #334155;
            border-left: 3px solid #13B077;
            margin-top: 10px;
            margin-bottom: 5px;
        }

        .footer {
            text-align: center;
            padding-top: 10px;
            border-top: 1px solid #e2e8f0;
            font-size: 8px;
            color: #94a3b8;
        }

        .page-break { page-break-after: always; }

        .summary {
            text-align: right;
            font-size: 9px;
            color: #64748b;
            margin-bottom: 10px;
        }
    </style>
</head>
<body>
    {{-- Header --}}
    <div class="header">
        <h1>{{ strtoupper($bengkel_name) }}</h1>
        <div class="subtitle">KATALOG PRODUK & DAFTAR HARGA</div>
        @if($bengkel_address || $bengkel_phone)
            <div class="contact">
                @if($bengkel_address){{ $bengkel_address }}@endif
                @if($bengkel_address && $bengkel_phone) &bull; @endif
                @if($bengkel_phone)Telp: {{ $bengkel_phone }}@endif
            </div>
        @endif
    </div>

    {{-- Filters Info --}}
    <div class="filters-info">
        <strong>Filter:</strong>
        Kategori: {{ $filters['category'] ?? 'Semua' }} |
        Brand: {{ $filters['brand'] ?? 'Semua' }} |
        Stok Tersedia: {{ $filters['in_stock'] ?? 'Semua' }} |
        Tier Harga: {{ $price_tier }}
    </div>

    {{-- Summary --}}
    <div class="summary">
        Total: <strong>{{ $products->count() }}</strong> produk | Dicetak: {{ $generated_at }}
    </div>

    {{-- Products Table --}}
    @php
        $grouped = $products->groupBy('category');
    @endphp

    @foreach($grouped as $category => $items)
        <div class="category-header">{{ $category }}</div>

        <table data-readonly-table="View cetak PDF server-side (DomPDF), tidak pernah hidup di browser -- lihat exports/catalog-pdf.blade.php.">
            <thead>
                <tr>
                    <th style="width: 5%">No</th>
                    <th style="width: 11%">SKU</th>
                    <th style="width: 14%">Barcode</th>
                    <th style="width: 26%">Nama Produk</th>
                    <th style="width: 11%">Brand</th>
                    <th style="width: 7%">Satuan</th>
                    <th style="width: 16%" class="text-right">Harga</th>
                    <th style="width: 10%" class="text-center">Stok</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items as $i => $product)
                    <tr>
                        <td class="text-center">{{ $i + 1 }}</td>
                        <td>{{ $product['sku'] }}</td>
                        <td style="font-size: 8px; word-break: break-all;">{{ $product['barcode'] ?: '-' }}</td>
                        <td>{{ $product['name'] }}</td>
                        <td>{{ $product['brand'] }}</td>
                        <td class="text-center">{{ $product['unit'] }}</td>
                        <td class="text-right">Rp {{ number_format($product['price'], 0, ',', '.') }}</td>
                        <td class="text-center {{ $product['stock'] > 10 ? 'stock-ok' : ($product['stock'] > 0 ? 'stock-low' : 'stock-out') }}">
                            {{ number_format($product['stock'], 0, ',', '.') }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    {{-- Footer --}}
    <div class="footer">
        <p>Katalog ini digenerate otomatis oleh <strong>BengkelPro v2.0</strong> pada {{ $generated_at }}</p>
        <p>Harga dan ketersediaan stok dapat berubah sewaktu-waktu tanpa pemberitahuan.</p>
    </div>
</body>
</html>
