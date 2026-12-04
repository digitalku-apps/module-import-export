<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 28px 32px 40px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9px; color: #1f2937; }
        .kop { width: 100%; border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 12px; }
        .kop td { vertical-align: middle; }
        .kop img { max-height: 56px; max-width: 120px; }
        .kop .name { font-size: 15px; font-weight: bold; }
        .kop .meta { font-size: 9px; color: #4b5563; }
        h1 { font-size: 13px; margin: 0 0 2px; }
        .sub { color: #6b7280; margin-bottom: 8px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f3f4f6; font-weight: bold; text-align: {{ $rtl ? 'right' : 'left' }}; }
        table.data th, table.data td { border: 1px solid #d1d5db; padding: 4px 5px; vertical-align: top; }
        table.data tr:nth-child(even) td { background: #fafafa; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .footer { position: fixed; bottom: -24px; left: 0; right: 0; font-size: 8px; color: #9ca3af; }
    </style>
</head>
<body>
    <table class="kop">
        <tr>
            @if ($letterhead['logo'])<td style="width: 130px;"><img src="{{ $letterhead['logo'] }}" alt=""></td>@endif
            <td>
                <div class="name">{{ $letterhead['name'] }}</div>
                @if ($letterhead['address'])<div class="meta">{!! nl2br(e($letterhead['address'])) !!}</div>@endif
                @if ($letterhead['contact'])<div class="meta">{{ $letterhead['contact'] }}</div>@endif
            </td>
        </tr>
    </table>

    <h1>{{ $title }}</h1>
    <div class="sub">{{ __('import-export::import-export.pdf.printed_at', ['time' => $printedAt->translatedFormat('d F Y H:i')]) }}</div>

    <table class="data">
        <thead>
            <tr>
                <th style="width: 18px;">#</th>
                @foreach ($headings as $heading)<th>{{ $heading }}</th>@endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $i => $row)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    @foreach ($row as $value)<td>{{ $value }}</td>@endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="footer">{{ $letterhead['name'] }} · {{ $title }}</div>
</body>
</html>
