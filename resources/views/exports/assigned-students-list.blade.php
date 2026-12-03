<table width="100%" border="0" cellpadding="1" cellspacing="0" style="border-collapse:collapse">
    <thead>
        <tr>
            @foreach ($headers as $header)
                <th style="border:solid 1px; font-weight:bold; text-align:left;">{{ $header }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
            <tr>
                @foreach ($row as $value)
                    <td style="border:solid 1px; mso-number-format:'\@';">{{ $value }}</td>
                @endforeach
            </tr>
        @empty
            <tr>
                <td colspan="{{ count($headers) }}" style="border:solid 1px; text-align:center;">{{ $emptyMessage ?? 'No assigned students found.' }}</td>
            </tr>
        @endforelse
    </tbody>
</table>
