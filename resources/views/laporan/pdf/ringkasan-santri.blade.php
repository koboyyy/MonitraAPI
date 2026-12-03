@extends('laporan.pdf.layout')

@section('styles')
    @page {
        margin: 10mm 11mm 12mm 11mm;
    }
    body {
        font-size: 8.5pt;
        line-height: 1.25;
    }
    .kop {
        margin-bottom: 6px;
        padding-bottom: 4px;
    }
    .section-title {
        font-size: 9pt;
        font-weight: bold;
        background-color: #f3f4f6;
        border: 1px solid #d1d5db;
        padding: 3px 6px;
        margin: 6px 0 0 0;
    }
    .kv-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 4px;
    }
    .kv-table td {
        border: 1px solid #d1d5db;
        padding: 3px 6px;
        font-size: 8.2pt;
    }
    .kv-label {
        width: 22%;
        color: #374151;
        background-color: #f9fafb;
    }
    .kv-val {
        width: 28%;
        font-weight: bold;
    }
@endsection

@section('content')
    @php
        $profil = $ringkasan['profil'];
        $kehadiran = $ringkasan['kehadiran'];
        $aktivitas = $ringkasan['aktivitas'];
        $perizinan = $ringkasan['perizinan'];
        $pelanggaran = $ringkasan['pelanggaran'];
        $keuangan = $ringkasan['keuangan'];
    @endphp

    <div class="section-title">1. Profil Santri</div>
    <table class="kv-table">
        <tr>
            <td class="kv-label">NIS</td>
            <td class="kv-val">{{ $profil['nis'] }}</td>
            <td class="kv-label">Kelas</td>
            <td class="kv-val">{{ $profil['kelas'] }}</td>
        </tr>
        <tr>
            <td class="kv-label">Nama</td>
            <td class="kv-val">{{ $profil['nama'] }}</td>
            <td class="kv-label">Asrama</td>
            <td class="kv-val">{{ $profil['asrama'] }}</td>
        </tr>
        <tr>
            <td class="kv-label">Status</td>
            <td class="kv-val">{{ strtoupper((string) $profil['status']) }}</td>
            <td class="kv-label">Wali</td>
            <td class="kv-val">{{ $profil['wali'] }}</td>
        </tr>
    </table>

    <div class="section-title">2. Kehadiran Periode</div>
    <table class="kv-table">
        <tr>
            <td class="kv-label">Hadir / Terlambat</td>
            <td class="kv-val">{{ $kehadiran['hadir'] }} / {{ $kehadiran['terlambat'] }}</td>
            <td class="kv-label">Izin / Sakit / Alpa</td>
            <td class="kv-val">{{ $kehadiran['izin'] }} / {{ $kehadiran['sakit'] }} / {{ $kehadiran['alpa'] }}</td>
        </tr>
        <tr>
            <td class="kv-label">Total Sesi</td>
            <td class="kv-val">{{ $kehadiran['total_sesi_dicatat'] }}</td>
            <td class="kv-label">Persen Hadir</td>
            <td class="kv-val">{{ $helper->formatCellDisplay($kehadiran['persen_hadir'], 'persen') }}</td>
        </tr>
    </table>

    <div class="section-title">3. Aktivitas &amp; Tahfidz Periode</div>
    <table class="kv-table">
        <tr>
            <td class="kv-label">Total Aktivitas</td>
            <td class="kv-val">{{ $aktivitas['total_aktivitas'] }}</td>
            <td class="kv-label">Setoran Tahfidz</td>
            <td class="kv-val">{{ $aktivitas['jumlah_setoran_tahfidz'] }}</td>
        </tr>
        <tr>
            <td class="kv-label">Total Ayat</td>
            <td class="kv-val">{{ $aktivitas['total_ayat'] }}</td>
            <td class="kv-label">Rata Nilai Tahfidz</td>
            <td class="kv-val">{{ $helper->formatCellDisplay($aktivitas['rata_nilai_tahfidz'], 'angka') }}</td>
        </tr>
    </table>

    <div class="section-title">4. Perizinan Periode</div>
    <table class="kv-table">
        <tr>
            <td class="kv-label">Jumlah Izin</td>
            <td class="kv-val">{{ $perizinan['jumlah_izin'] }}</td>
            <td class="kv-label">Sedang Izin / Disetujui</td>
            <td class="kv-val">{{ $perizinan['sedang_izin'] }} / {{ $perizinan['disetujui'] }}</td>
        </tr>
        <tr>
            <td class="kv-label">Kembali / Terlambat</td>
            <td class="kv-val">{{ $perizinan['kembali'] }} / {{ $perizinan['terlambat_kembali'] }}</td>
            <td class="kv-label">Total Hari Terlambat</td>
            <td class="kv-val">{{ $perizinan['total_terlambat_hari'] }} hari</td>
        </tr>
    </table>

    <div class="section-title">5. Kedisiplinan &amp; Pembinaan</div>
    <table class="kv-table">
        <tr>
            <td class="kv-label">Pelanggaran (R/S/B)</td>
            <td class="kv-val">{{ $pelanggaran['ringan'] }} / {{ $pelanggaran['sedang'] }} / {{ $pelanggaran['berat'] }}</td>
            <td class="kv-label">Poin Periode / Tahun Ajaran</td>
            <td class="kv-val">{{ $pelanggaran['poin_periode'] }} / {{ $pelanggaran['total_poin_tahun_ajaran'] }}</td>
        </tr>
        <tr>
            <td class="kv-label">Jumlah Pembinaan</td>
            <td class="kv-val">{{ $pelanggaran['jumlah_pembinaan'] }}</td>
            <td class="kv-label">Status Pembinaan Terakhir</td>
            <td class="kv-val">{{ $pelanggaran['status_terakhir_pembinaan'] ?? '-' }}</td>
        </tr>
    </table>

    <div class="section-title">6. Keuangan (Posisi Saat Ini)</div>
    <table class="kv-table">
        <tr>
            <td class="kv-label">Tagihan Belum Lunas</td>
            <td class="kv-val">{{ $keuangan['tagihan_belum_lunas']['jumlah'] }} ({{ $helper->formatUang((int) $keuangan['tagihan_belum_lunas']['total_sisa']) }})</td>
            <td class="kv-label">Tunggakan</td>
            <td class="kv-val">{{ $keuangan['tunggakan']['jumlah'] }} ({{ $helper->formatUang((int) $keuangan['tunggakan']['total_sisa']) }})</td>
        </tr>
        <tr>
            <td class="kv-label">Saldo Uang Saku</td>
            <td class="kv-val" colspan="3">{{ $helper->formatUang((int) $keuangan['saldo_uang_saku']) }}</td>
        </tr>
    </table>
@endsection
