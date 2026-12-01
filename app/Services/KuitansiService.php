<?php

namespace App\Services;

use App\Models\Pembayaran;
use Barryvdh\DomPDF\Facade\Pdf;

class KuitansiService
{
    public function render(Pembayaran $pembayaran): string
    {
        $pembayaran->loadMissing([
            'tagihan.santri',
            'tagihan.jenisTagihan',
            'pencatat',
        ]);
        $tagihan = $pembayaran->tagihan;
        $santri = $tagihan->santri;
        $pondok = e((string) config('app.pondok_name', 'Pondok Pesantren'));
        $voidMarker = $pembayaran->is_void ? '<h2 style="color:#b91c1c">VOID</h2>' : '';
        $periode = $tagihan->periode === null ? 'Sekali' : e($tagihan->periode);
        $html = sprintf(
            '<!doctype html><html lang="id"><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:12px;color:#111}h1{text-align:center}.void{color:#b91c1c}table{width:100%%;border-collapse:collapse}td{padding:8px;border-bottom:1px solid #ddd}.amount{text-align:right;font-size:16px;font-weight:bold}</style></head><body><h1>%s</h1><h2 style="text-align:center">Kuitansi Pembayaran</h2>%s<table><tr><td>Nomor kuitansi</td><td>%s</td></tr><tr><td>Nama santri</td><td>%s</td></tr><tr><td>NIS</td><td>%s</td></tr><tr><td>Jenis tagihan / periode</td><td>%s / %s</td></tr><tr><td>Tanggal pembayaran</td><td>%s</td></tr><tr><td>Metode</td><td>%s</td></tr><tr><td>Petugas</td><td>%s</td></tr><tr><td>Jumlah</td><td class="amount">Rp %s</td></tr></table></body></html>',
            $pondok,
            $voidMarker,
            e($pembayaran->no_kuitansi),
            e($santri->nama),
            e($santri->nis),
            e($tagihan->jenisTagihan->nama),
            $periode,
            e($pembayaran->tgl_bayar->format('d/m/Y')),
            e($pembayaran->metode->value),
            e($pembayaran->pencatat?->name ?? '-'),
            number_format((int) $pembayaran->jumlah, 0, ',', '.'),
        );

        return Pdf::loadHTML($html, 'UTF-8')->setPaper('a4')->output();
    }
}
