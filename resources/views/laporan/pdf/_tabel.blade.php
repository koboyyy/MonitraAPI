<table class="data-table">
    <thead>
        <tr>
            @foreach($kolom as $col)
                <th class="{{ in_array($col['tipe'], ['angka', 'uang', 'persen'], true) ? 'num' : '' }}">
                    {{ $col['label'] }}
                </th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse($baris as $row)
            <tr>
                @foreach($kolom as $col)
                    <td class="{{ in_array($col['tipe'], ['angka', 'uang', 'persen'], true) ? 'num' : '' }}">
                        {{ $helper->formatCellDisplay($row[$col['key']] ?? null, $col['tipe']) }}
                    </td>
                @endforeach
            </tr>
        @empty
            <tr>
                <td colspan="{{ count($kolom) }}" class="empty-cell">Tidak ada data pada periode ini.</td>
            </tr>
        @endforelse
    </tbody>
    <tfoot>
        <tr>
            @foreach($kolom as $index => $col)
                <td class="{{ in_array($col['tipe'], ['angka', 'uang', 'persen'], true) ? 'num' : '' }}">
                    @if($index === 0)
                        TOTAL
                    @else
                        @php $val = $totalRow[$col['key']] ?? null; @endphp
                        {{ $val === null ? '' : $helper->formatCellDisplay($val, $col['tipe']) }}
                    @endif
                </td>
            @endforeach
        </tr>
    </tfoot>
</table>

@if(!empty($summaryLines))
    <table class="summary-box">
        @foreach($summaryLines as $item)
            <tr>
                <td class="label">{{ $item['label'] }}</td>
                <td class="val">{{ $item['nilai'] }}</td>
            </tr>
        @endforeach
    </table>
@endif
