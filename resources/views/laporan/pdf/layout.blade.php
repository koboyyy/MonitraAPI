<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $kop['judul'] }}</title>
    <style>
        @page {
            margin: 14mm 12mm 16mm 12mm;
        }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9pt;
            color: #111827;
            margin: 0;
            padding: 0;
        }
        .kop {
            border-bottom: 2px solid #1f2937;
            padding-bottom: 6px;
            margin-bottom: 10px;
        }
        .kop-header {
            width: 100%;
            border-collapse: collapse;
        }
        .kop-header td {
            border: none;
            padding: 0;
            vertical-align: middle;
        }
        .kop-pondok {
            font-size: 13pt;
            font-weight: bold;
            margin: 0;
        }
        .kop-alamat {
            font-size: 8.5pt;
            color: #4b5563;
            margin: 2px 0 0 0;
        }
        .kop-judul {
            font-size: 11pt;
            font-weight: bold;
            margin: 6px 0 3px 0;
            text-transform: uppercase;
        }
        .kop-meta {
            width: 100%;
            border-collapse: collapse;
            font-size: 8.5pt;
            color: #374151;
        }
        .kop-meta td {
            border: none;
            padding: 1px 0;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
        }
        .data-table th,
        .data-table td {
            border: 1px solid #d1d5db;
            padding: 4px 6px;
            font-size: 8.5pt;
        }
        .data-table th {
            background-color: #f3f4f6;
            font-weight: bold;
            text-align: left;
        }
        .data-table th.num,
        .data-table td.num {
            text-align: right;
        }
        .data-table tfoot td {
            background-color: #e5e7eb;
            font-weight: bold;
        }
        .summary-box {
            margin-top: 10px;
            width: 50%;
            border-collapse: collapse;
        }
        .summary-box td {
            border: 1px solid #d1d5db;
            padding: 4px 8px;
            font-size: 8.5pt;
        }
        .summary-box td.label {
            background-color: #f9fafb;
            font-weight: bold;
        }
        .summary-box td.val {
            text-align: right;
        }
        .empty-cell {
            text-align: center;
            color: #6b7280;
            padding: 14px;
        }
        .footer {
            position: fixed;
            bottom: -11mm;
            left: 0;
            right: 0;
            font-size: 8pt;
            color: #6b7280;
            border-top: 1px solid #e5e7eb;
            padding-top: 3px;
        }
        .footer-right {
            float: right;
        }
        .page-number:after {
            content: "Halaman " counter(page);
        }
        @yield('styles')
    </style>
</head>
<body>
    <div class="kop">
        <table class="kop-header">
            <tr>
                @if(!empty($kop['logo_path']) && file_exists($kop['logo_path']))
                    <td style="width: 48px; padding-right: 10px;">
                        <img src="{{ $kop['logo_path'] }}" alt="Logo" style="max-height: 44px; max-width: 44px;">
                    </td>
                @endif
                <td>
                    <p class="kop-pondok">{{ $kop['nama_pondok'] }}</p>
                    @if(!empty($kop['alamat']))
                        <p class="kop-alamat">{{ $kop['alamat'] }}</p>
                    @endif
                </td>
            </tr>
        </table>
        <p class="kop-judul">{{ $kop['judul'] }} ({{ $kop['kode'] }})</p>
        <table class="kop-meta">
            <tr>
                <td style="width: 55%;">Periode: {{ $kop['periode_teks'] }}</td>
                <td style="width: 45%; text-align: right;">Tanggal cetak: {{ $kop['tanggal_cetak'] }}</td>
            </tr>
            <tr>
                <td>Filter: {{ $kop['filter_teks'] }}</td>
                <td style="text-align: right;">Dicetak oleh: {{ $kop['dicetak_oleh'] }}</td>
            </tr>
        </table>
    </div>

    <div class="footer">
        <span>{{ $kop['nama_pondok'] }} — {{ $kop['kode'] }}</span>
        <span class="footer-right page-number"></span>
    </div>

    @yield('content')
</body>
</html>
