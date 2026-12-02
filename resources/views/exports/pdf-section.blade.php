<h2>{{ $section->title }}</h2>

@if ($section->columns !== [] && $section->rows !== [])
    <table class="data" dir="rtl" repeat_header="1">
        <thead>
            <tr>
                @foreach ($section->columns as $column)
                    <th>{{ $column }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($section->rows as $row)
                <tr>
                    @foreach ($row as $cell)
                        <td>{{ \App\Support\Export\ReportSection::text($cell) }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@if ($section->note)
    <div class="note">{{ $section->note }}</div>
@endif
