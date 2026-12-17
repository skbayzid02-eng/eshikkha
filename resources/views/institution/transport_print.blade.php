<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        @if($mode === 'receipt')
            পরিবহন ফি রসিদ
        @elseif($mode === 'routes')
            রুট ও স্টপেজ শিডিউল
        @else
            স্কুল বাস শিক্ষার্থী রোস্টার
        @endif
        | {{ $institution->name }}
    </title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Hind Siliguri', sans-serif; background: #f1f5f9; color: #0f172a; padding: 20px; font-size: 12px; }
        .toolbar { max-width: 960px; margin: 0 auto 16px auto; background: #fff; border: 1px solid #cbd5e1; border-radius: 12px; padding: 12px 18px; display: flex; align-items: center; justify-content: space-between; }
        .btn { border: none; border-radius: 8px; padding: 8px 16px; font-family: inherit; font-size: 13px; font-weight: 700; cursor: pointer; text-decoration: none; }
        .btn-primary { background: #059669; color: #fff; }
        .btn-secondary { background: #e2e8f0; color: #334155; }
        .sheet { max-width: 960px; margin: 0 auto 20px auto; background: #fff; border: 1.5px solid #cbd5e1; border-radius: 14px; padding: 28px; }
        .header { text-align: center; border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 18px; }
        .inst-name { font-size: 22px; font-weight: 700; color: #064e3b; }
        .inst-sub { font-size: 12px; color: #475569; margin-top: 2px; }
        .pill { display: inline-block; margin-top: 8px; padding: 4px 16px; border-radius: 999px; background: #0f172a; color: #fff; font-weight: 700; font-size: 13px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        th, td { border: 1px solid #cbd5e1; padding: 7px 8px; text-align: left; }
        th { background: #0f172a; color: #fff; font-weight: 700; font-size: 11px; }
        tr:nth-child(even) td { background: #f8fafc; }
        .signatures { display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px; margin-top: 42px; }
        .sig { text-align: center; }
        .sig-line { border-top: 1px solid #334155; width: 78%; margin: 0 auto 6px auto; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { border: none; border-radius: 0; padding: 8px; max-width: 100%; }
            @page { size: A4 portrait; margin: 12mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <strong>পরিবহন ব্যবস্থাপনা প্রিন্ট</strong>
        <div style="display:flex; gap:8px;">
            <a href="{{ route('institution.transport') }}" class="btn btn-secondary">ফিরে যান</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">প্রিন্ট / PDF</button>
        </div>
    </div>

    @if($mode === 'receipt' && $fee)
    <div class="sheet">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="inst-sub">{{ $institution->address ?? '' }} @if($institution->eiin) | EIIN: {{ $institution->eiin }} @endif</div>
            <div class="pill">পরিবহন ফি আদায়ের রসিদ (Transport Fee Receipt)</div>
        </div>
        <table>
            <tr>
                <th style="width:22%;">ইনভয়েস নং</th>
                <td style="width:28%;"><strong>{{ $fee->invoice_no }}</strong></td>
                <th style="width:22%;">তারিখ</th>
                <td style="width:28%;">{{ $fee->paid_at?->format('d M, Y h:i A') ?? now()->format('d M, Y') }}</td>
            </tr>
            <tr>
                <th>শিক্ষার্থীর নাম</th>
                <td><strong>{{ $fee->student?->name ?? '-' }}</strong></td>
                <th>শ্রেণি ও রোল</th>
                <td>{{ $fee->student?->academicClass?->name ?? '-' }} (রোল: {{ $fee->student?->roll_number ?? '-' }})</td>
            </tr>
            <tr>
                <th>বিবরণ</th>
                <td>{{ $fee->title }}</td>
                <th>পেমেন্ট মাধ্যম</th>
                <td>{{ $fee->payment_method ?? 'Cash' }} ({{ $fee->transaction_id ?? '-' }})</td>
            </tr>
            <tr>
                <th>মোট পরিশোধিত</th>
                <td colspan="3"><strong>৳{{ number_format((float)$fee->paid_amount, 2) }}</strong></td>
            </tr>
        </table>
        <div class="signatures">
            <div class="sig"><div class="sig-line"></div><div>অভিভাবকের স্বাক্ষর</div></div>
            <div class="sig"><div class="sig-line"></div><div>হিসাবরক্ষক</div></div>
            <div class="sig"><div class="sig-line"></div><div>অধ্যক্ষ / প্রধান শিক্ষক</div></div>
        </div>
    </div>

    @elseif($mode === 'routes')
    <div class="sheet">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="pill">স্কুল বাস রুট ও স্টপেজ শিডিউল</div>
        </div>
        @forelse($routes as $route)
        <div style="margin-bottom:16px;">
            <h3 style="margin-bottom:6px;">{{ $route->name }} ({{ $route->start_point }} &rarr; {{ $route->end_point }}) — বাস: {{ $route->vehicle?->bus_number ?? 'নির্ধারিত নয়' }}</h3>
            <table>
                <thead><tr><th>ক্রম</th><th>স্টপেজ</th><th>পিকআপ সময়</th><th>ড্রপ সময়</th><th>মাসিক ফি</th></tr></thead>
                <tbody>
                    @forelse($route->stops as $stop)
                    <tr>
                        <td>{{ $stop->sort_order }}</td>
                        <td><strong>{{ $stop->stop_name }}</strong></td>
                        <td>{{ $stop->pickup_time ?? '-' }}</td>
                        <td>{{ $stop->drop_time ?? '-' }}</td>
                        <td>৳{{ number_format((float)($stop->monthly_fee ?? $route->monthly_fee), 0) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" style="text-align:center;">কোনো স্টপেজ যুক্ত নেই।</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @empty
        <p style="text-align:center;">কোনো রুট পাওয়া যায়নি।</p>
        @endforelse
    </div>

    @else
    <div class="sheet">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="pill">স্কুল বাসভিত্তিক শিক্ষার্থী রোস্টার</div>
        </div>
        <table>
            <thead>
                <tr><th>ক্রমিক</th><th>শিক্ষার্থী ও শ্রেণি</th><th>বাস ও চালক</th><th>রুট ও স্টপেজ</th><th>সিট</th><th>মাসিক ফি</th></tr>
            </thead>
            <tbody>
                @forelse($allocations as $i => $a)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td><strong>{{ $a->student?->name ?? '-' }}</strong> ({{ $a->student?->academicClass?->name ?? '-' }}, রোল: {{ $a->student?->roll_number ?? '-' }})</td>
                    <td>{{ $a->vehicle?->bus_number ?? '-' }} ({{ $a->vehicle?->driver_name ?? '-' }})</td>
                    <td>{{ $a->route?->name ?? '-' }} — {{ $a->stop?->stop_name ?? '-' }}</td>
                    <td>{{ $a->seat_no ?? '-' }}</td>
                    <td>৳{{ number_format((float)$a->monthly_fee, 0) }}</td>
                </tr>
                @empty
                <tr><td colspan="6" style="text-align:center;">কোনো সক্রিয় বাস বরাদ্দ নেই।</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @endif
</body>
</html>
