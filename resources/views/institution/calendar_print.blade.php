<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        @if($mode === 'notice')
            অফিসিয়াল ছুটির নোটিশ
        @else
            বার্ষিক শিক্ষাপঞ্জি ও ছুটির তালিকা ({{ $selectedYear }})
        @endif
        | {{ $institution->name }}
    </title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Hind Siliguri', sans-serif; background: #f1f5f9; color: #0f172a; padding: 20px; font-size: 13px; }
        .toolbar { max-width: 960px; margin: 0 auto 16px auto; background: #fff; border: 1px solid #cbd5e1; border-radius: 12px; padding: 12px 18px; display: flex; align-items: center; justify-content: space-between; }
        .btn { border: none; border-radius: 8px; padding: 8px 16px; font-family: inherit; font-size: 13px; font-weight: 700; cursor: pointer; text-decoration: none; }
        .btn-primary { background: #059669; color: #fff; }
        .btn-secondary { background: #e2e8f0; color: #334155; }
        .sheet { max-width: 960px; margin: 0 auto 20px auto; background: #fff; border: 1.5px solid #cbd5e1; border-radius: 14px; padding: 32px; }
        .header { text-align: center; border-bottom: 2px solid #0f172a; padding-bottom: 14px; margin-bottom: 22px; }
        .inst-name { font-size: 24px; font-weight: 700; color: #064e3b; }
        .inst-sub { font-size: 12px; color: #475569; margin-top: 2px; }
        .pill { display: inline-block; margin-top: 10px; padding: 5px 18px; border-radius: 999px; background: #0f172a; color: #fff; font-weight: 700; font-size: 14px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 18px; font-size: 12px; }
        th, td { border: 1px solid #cbd5e1; padding: 7px 9px; text-align: left; }
        th { background: #0f172a; color: #fff; font-weight: 700; }
        tr:nth-child(even) td { background: #f8fafc; }
        .notice-body { font-size: 15px; line-height: 1.9; margin: 24px 0; text-align: justify; }
        .signature { margin-top: 64px; text-align: right; }
        .sig-line { display: inline-block; border-top: 1px solid #334155; padding-top: 6px; min-width: 220px; text-align: center; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { border: none; border-radius: 0; padding: 12px; max-width: 100%; }
            @page { size: A4 portrait; margin: 14mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <strong>শিক্ষাপঞ্জি ও ছুটির নোটিশ প্রিন্ট</strong>
        <div style="display:flex; gap:8px;">
            <a href="{{ route('institution.calendar', ['year' => $selectedYear]) }}" class="btn btn-secondary">ফিরে যান</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">প্রিন্ট / PDF</button>
        </div>
    </div>

    @if($mode === 'notice' && $event)
    <div class="sheet">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="inst-sub">{{ $institution->address ?? '' }} @if($institution->eiin) | EIIN: {{ $institution->eiin }} @endif</div>
            <div class="pill">{{ $event->eventTypeLabel() }} নোটিশ</div>
        </div>
        <div style="display:flex; justify-content:space-between; font-size:12px; color:#475569; margin-bottom:18px;">
            <div>স্মারক নং: {{ $institution->code }}/CAL/{{ $event->start_date->format('Y') }}/{{ str_pad((string)$event->id, 3, '0', STR_PAD_LEFT) }}</div>
            <div>তারিখ: {{ ($event->notice_published_at ?? now())->format('d M, Y') }}</div>
        </div>

        <div style="font-size:16px; font-weight:700; margin-bottom:12px;">বিষয়: {{ $event->title }} উপলক্ষে {{ $event->is_school_closed ? 'ছুটি' : 'বিশেষ অনুষ্ঠান' }} প্রসঙ্গে।</div>

        <div class="notice-body">
            @if($event->notice?->content)
                {!! nl2br(e($event->notice->content)) !!}
            @else
                এতদ্বারা {{ $institution->name }} এর সকল শিক্ষার্থী, শিক্ষক, কর্মচারী ও অভিভাবকদের অবগতির জন্য জানানো যাচ্ছে যে,
                <strong>{{ $event->title }}</strong> ({{ $event->eventTypeLabel() }}) উপলক্ষে আগামী
                <strong>{{ $event->start_date->format('d M, Y') }}</strong>
                @if(!$event->start_date->equalTo($event->end_date))
                    থেকে <strong>{{ $event->end_date->format('d M, Y') }}</strong> পর্যন্ত (মোট {{ $event->days_count }} দিন)
                @endif
                {{ $event->is_school_closed ? 'প্রতিষ্ঠানের সকল শ্রেণি ও একাডেমিক কার্যক্রম বন্ধ থাকবে।' : 'প্রতিষ্ঠানে নির্ধারিত সময়সূচি অনুযায়ী বিশেষ অনুষ্ঠান অনুষ্ঠিত হবে।' }}
                @if($event->description)
                    <br><br><strong>বিশেষ নির্দেশনা:</strong> {{ $event->description }}
                @endif
            @endif
        </div>

        <div class="signature">
            <div class="sig-line">
                <strong>অধ্যক্ষ / প্রধান শিক্ষক</strong><br>
                {{ $institution->name }}
            </div>
        </div>
    </div>

    @else
    <div class="sheet">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="inst-sub">{{ $institution->address ?? '' }} @if($institution->eiin) | EIIN: {{ $institution->eiin }} @endif</div>
            <div class="pill">বার্ষিক শিক্ষাপঞ্জি ও ছুটির তালিকা — {{ $selectedYear }}</div>
        </div>
        <table>
            <thead>
                <tr><th>ক্রমিক</th><th>তারিখ</th><th>দিন</th><th>শিরোনাম</th><th>ধরন</th><th>শ্রেণি কার্যক্রম</th></tr>
            </thead>
            <tbody>
                @forelse($events as $i => $ev)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $ev->start_date->format('d M Y') }} @if(!$ev->start_date->equalTo($ev->end_date)) – {{ $ev->end_date->format('d M Y') }} @endif</td>
                    <td>{{ $ev->days_count }} দিন</td>
                    <td><strong>{{ $ev->title }}</strong></td>
                    <td>{{ $ev->eventTypeLabel() }}</td>
                    <td>{{ $ev->is_school_closed ? 'বন্ধ' : 'খোলা / অনুষ্ঠান' }}</td>
                </tr>
                @empty
                <tr><td colspan="6" style="text-align:center;">কোনো ছুটি বা ইভেন্ট যুক্ত নেই।</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @endif
</body>
</html>
