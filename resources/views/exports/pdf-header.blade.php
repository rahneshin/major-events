<table width="100%" dir="rtl" style="margin-bottom:3mm;">
    <tr>
        <td style="border:none;text-align:right;vertical-align:middle;">
            <h1>{{ $report->title }}</h1>
            <div class="sub">{{ $report->subtitle }}@if ($report->organizationName) — {{ $report->organizationName }}@endif</div>
        </td>
        @if ($logo)
            <td width="22%" style="border:none;text-align:left;vertical-align:middle;">
                <img src="{{ $logo }}" style="max-height:18mm;max-width:40mm;">
            </td>
        @endif
    </tr>
</table>

<table class="meta" width="100%" dir="rtl" style="margin-bottom:2mm;">
    @foreach ($report->meta as [$key, $value])
        <tr>
            <td class="k">{{ $key }}</td>
            <td>{{ $value }}</td>
        </tr>
    @endforeach
</table>
