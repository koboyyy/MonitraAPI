<?php

namespace App\Services;

use App\Models\RaporMingguan;
use Barryvdh\DomPDF\Facade\Pdf;

class RaporPdfService
{
    public function render(RaporMingguan $rapor): string
    {
        $rapor->loadMissing('santri');
        $data = $rapor->data ?? [];
        $santri = $data['santri'] ?? [];
        $periode = $data['periode'] ?? [];

        $html = '<!doctype html><html lang="id"><head><meta charset="utf-8"><style>'
            .'@page{margin:18mm}body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#111}'
            .'h1{text-align:center;font-size:18px}h2{font-size:13px;border-bottom:1px solid #999}'
            .'table{width:100%;border-collapse:collapse}td,th{padding:5px;border:1px solid #ddd}'
            .'.footer{position:absolute;bottom:0;width:100%;text-align:center;font-size:9px}'
            .'</style></head><body>'
            .'<h1>Rapor Mingguan Santri</h1>'
            .'<table><tr><td>Nama</td><td>'.e((string) ($santri['nama'] ?? '')).'</td></tr>'
            .'<tr><td>NIS</td><td>'.e((string) ($santri['nis'] ?? '')).'</td></tr>'
            .'<tr><td>Periode</td><td>'.e((string) ($periode['mulai'] ?? '')).' s/d '.e((string) ($periode['selesai'] ?? '')).'</td></tr></table>'
            .'<h2>Ringkasan</h2><p>'.e((string) ($data['pesan_pembuka'] ?? '')).'</p>'
            .'<table>'
            .'<tr><td>Kehadiran</td><td>'.e((string) (($data['kehadiran']['persen_hadir'] ?? '-') ?? '-')).'%</td></tr>'
            .'<tr><td>Poin minggu ini</td><td>'.e((string) (($data['disiplin']['poin_minggu_ini'] ?? 0))).'</td></tr>'
            .'<tr><td>Setoran tahfidz</td><td>'.e((string) (($data['tahfidz']['jumlah_setoran'] ?? 0))).'</td></tr>'
            .'<tr><td>Total sisa tagihan</td><td>Rp '.number_format((int) (($data['tagihan']['total_sisa'] ?? 0)), 0, ',', '.').'</td></tr>'
            .'</table>'
            .'<div class="footer">Rahasia - untuk wali santri</div>'
            .'</body></html>';

        return Pdf::loadHTML($html, 'UTF-8')->setPaper('a4', 'portrait')->output();
    }
}
