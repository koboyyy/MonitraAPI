@extends('laporan.pdf.layout')

@section('content')
    @include('laporan.pdf._tabel', [
        'kolom' => $kolom,
        'baris' => $baris,
        'totalRow' => $totalRow,
        'summaryLines' => $summaryLines,
        'helper' => $helper,
    ])
@endsection
