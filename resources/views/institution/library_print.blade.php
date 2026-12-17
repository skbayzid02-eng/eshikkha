<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        @if($mode === 'receipt')
            লাইব্রেরি জরিমানা রসিদ
        @elseif($mode === 'fines')
            বিলম্ব জরিমানার বিবরণী
        @elseif($mode === 'issues')
            বই প্রদান ও ফেরত রেজিস্টার
        @else
            গ্রন্থাগারের বইয়ের তালিকা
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
        <strong>গ্রন্থাগার ব্যবস্থাপনা প্রিন্ট</strong>
        <div style="display:flex; gap:8px;">
            <a href="{{ route('institution.library') }}" class="btn btn-secondary">ফিরে যান</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">প্রিন্ট / PDF</button>
        </div>
    </div>

    @if($mode === 'receipt' && $issue)
    <div class="sheet">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="inst-sub">{{ $institution->address ?? '' }} @if($institution->eiin) | EIIN: {{ $institution->eiin }} @endif</div>
            <div class="pill">লাইব্রেরি বই ফেরত ও বিলম্ব জরিমানা রসিদ</div>
        </div>
        <table>
            <tr>
                <th style="width:22%;">ইস্যু নম্বর</th>
                <td style="width:28%;"><strong>{{ $issue->issue_no }}</strong></td>
                <th style="width:22%;">তারিখ</th>
                <td style="width:28%;">{{ $issue->returned_at?->format('d M, Y') ?? now()->format('d M, Y') }}</td>
            </tr>
            <tr>
                <th>শিক্ষার্থীর নাম</th>
                <td><strong>{{ $issue->student?->name ?? '-' }}</strong></td>
                <th>শ্রেণি ও রোল</th>
                <td>{{ $issue->student?->academicClass?->name ?? '-' }} (রোল: {{ $issue->student?->roll_number ?? '-' }})</td>
            </tr>
            <tr>
                <th>বইয়ের নাম</th>
                <td><strong>{{ $issue->book?->title ?? '-' }}</strong></td>
                <th>প্রদান / শেষ তারিখ</th>
                <td>{{ $issue->issue_date?->format('d M Y') }} – {{ $issue->due_date?->format('d M Y') }}</td>
            </tr>
            <tr>
                <th>বিলম্ব (দিন)</th>
                <td><strong>{{ $issue->late_days }} দিন</strong> (৳{{ number_format((float)$issue->daily_fine_rate, 0) }}/দিন)</td>
                <th>মোট জরিমানা</th>
                <td><strong>৳{{ number_format((float)$issue->fine_amount, 2) }} ({{ $issue->fineStatusLabel() }})</strong></td>
            </tr>
        </table>
        <div class="signatures">
            <div class="sig"><div class="sig-line"></div><div>শিক্ষার্থীর স্বাক্ষর</div></div>
            <div class="sig"><div class="sig-line"></div><div>লাইব্রেরিয়ান ({{ $issue->returned_by ?? 'অফিস' }})</div></div>
            <div class="sig"><div class="sig-line"></div><div>অধ্যক্ষ / প্রধান শিক্ষক</div></div>
        </div>
    </div>

    @elseif($mode === 'fines')
    <div class="sheet">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="pill">লাইব্রেরি বিলম্ব জরিমানা বিবরণী</div>
        </div>
        <table>
            <thead>
                <tr><th>ইস্যু নং</th><th>শিক্ষার্থী</th><th>বই</th><th>দেরি</th><th>জরিমানা</th><th>পরিশোধিত</th><th>অবস্থা</th></tr>
            </thead>
            <tbody>
                @forelse($fineIssues as $fi)
                <tr>
                    <td>{{ $fi->issue_no }}</td>
                    <td><strong>{{ $fi->student?->name ?? '-' }}</strong></td>
                    <td>{{ $fi->book?->title ?? '-' }}</td>
                    <td>{{ $fi->currentLateDays() }} দিন</td>
                    <td>৳{{ number_format($fi->estimatedFine(), 0) }}</td>
                    <td>৳{{ number_format((float)$fi->fine_paid_amount, 0) }}</td>
                    <td>{{ $fi->fineStatusLabel() }}</td>
                </tr>
                @empty
                <tr><td colspan="7" style="text-align:center;">কোনো বিলম্ব জরিমানা নেই।</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @elseif($mode === 'issues')
    <div class="sheet">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="pill">বই প্রদান ও ফেরত রেজিস্টার</div>
        </div>
        <table>
            <thead>
                <tr><th>ইস্যু নং</th><th>শিক্ষার্থী</th><th>বই</th><th>প্রদান</th><th>শেষ তারিখ</th><th>ফেরত</th><th>অবস্থা</th></tr>
            </thead>
            <tbody>
                @forelse($issues as $i)
                <tr>
                    <td>{{ $i->issue_no }}</td>
                    <td><strong>{{ $i->student?->name ?? '-' }}</strong></td>
                    <td>{{ $i->book?->title ?? '-' }}</td>
                    <td>{{ $i->issue_date?->format('d M Y') }}</td>
                    <td>{{ $i->due_date?->format('d M Y') }}</td>
                    <td>{{ $i->returned_at?->format('d M Y') ?? '-' }}</td>
                    <td>{{ $i->statusLabel() }}</td>
                </tr>
                @empty
                <tr><td colspan="7" style="text-align:center;">কোনো রেকর্ড নেই।</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @else
    <div class="sheet">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="pill">গ্রন্থাগারের বইয়ের তালিকা (Book Catalog)</div>
        </div>
        <table>
            <thead>
                <tr><th>ক্রমিক</th><th>অ্যাকসেশন নং</th><th>বইয়ের নাম</th><th>লেখক</th><th>ক্যাটাগরি</th><th>শেলফ</th><th>মোট/উপলব্ধ</th><th>দৈনিক জরিমানা</th></tr>
            </thead>
            <tbody>
                @forelse($books as $idx => $b)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td>{{ $b->accession_no }}</td>
                    <td><strong>{{ $b->title }}</strong></td>
                    <td>{{ $b->author ?? '-' }}</td>
                    <td>{{ $b->category?->name ?? 'সাধারণ' }}</td>
                    <td>{{ $b->shelf_no ?? '-' }}</td>
                    <td>{{ $b->available_copies }} / {{ $b->total_copies }}</td>
                    <td>৳{{ number_format((float)$b->daily_fine_rate, 0) }}</td>
                </tr>
                @empty
                <tr><td colspan="8" style="text-align:center;">কোনো বই নেই।</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @endif
</body>
</html>
