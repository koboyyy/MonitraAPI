<?php

namespace App\Enums;

enum TipeNotifikasi: string
{
    case KehadiranAlpa = 'kehadiran_alpa';
    case PerizinanDiajukan = 'perizinan_diajukan';
    case PerizinanDisetujui = 'perizinan_disetujui';
    case PerizinanDitolak = 'perizinan_ditolak';
    case PerizinanBerangkat = 'perizinan_berangkat';
    case PerizinanKembali = 'perizinan_kembali';
    case PerizinanTerlambatKembali = 'perizinan_terlambat_kembali';
    case PerizinanDibatalkan = 'perizinan_dibatalkan';
    case PelanggaranBaru = 'pelanggaran_baru';
    case PembinaanBaru = 'pembinaan_baru';
    case TagihanBaru = 'tagihan_baru';
    case PembayaranDiterima = 'pembayaran_diterima';
    case PembayaranVoid = 'pembayaran_void';
    case TagihanH3 = 'tagihan_h3';
    case TagihanLewatTempo = 'tagihan_lewat_tempo';
    case UangSakuTransaksi = 'uang_saku_transaksi';
    case RaporMingguan = 'rapor_mingguan';
}
