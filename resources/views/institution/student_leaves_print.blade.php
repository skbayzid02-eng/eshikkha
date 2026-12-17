<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        @if($mode === 'order')
            শিক্ষার্থী ছুটি মঞ্জুরি পত্র
        @else
            শিক্ষার্থীদের ছুটির ইতিহাস ({{ $selectedYear }})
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
        .signatures { display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px; margin-top: 48px; }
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
        <strong>শিক্ষার্থী ছুটি ব্যবস্থাপনা প্রিন্ট</strong>
        <div style="display:flex; gap:8px;">
            <a href="{{ route('institution.student-leaves', ['year' => $selectedYear]) }}" class="btn btn-secondary">ফিরে যান</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">প্রিন্ট / PDF</button>
        </div>
    </div>

    @if($mode === 'order' && $leave)
    <div class="sheet">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="inst-sub">{{ $institution->address ?? '' }} @if($institution->eiin) | EIIN: {{ $institution->eiin }} @endif</div>
            <div class="pill">শিক্ষার্থী ছুটি মঞ্জুরি পত্র (Student Leave Slip)</div>
        </div>
        <table>
            <tr>
                <th style="width:22%;">শিক্ষার্থীর নাম</th>
                <td style="width:28%;"><strong>{{ $leave->student?->name ?? '-' }}</strong></td>
                <th style="width:22%;">শ্রেণি ও রোল</th>
                <td style="width:28%;">{{ $leave->student?->academicClass?->name ?? '-' }} (রোল: {{ $leave->student?->roll_number ?? '-' }})</td>
            </tr>
            <tr>
                <th>আবেদনের মাধ্যম</th>
                <td><strong>{{ $leave->appliedByLabel() }}</strong></td>
                <th>অভিভাবক ও মোবাইল</th>
                <td>{{ $leave->guardian_name ?? $leave->student?->guardian_name ?? '-' }} ({{ $leave->guardian_phone ?? $leave->student?->guardian_phone ?? '-' }})</td>
            </tr>
            <tr>
                <th>ছুটির ধরন ও সময়কাল</th>
                <td>{{ $leave->leaveTypeLabel() }} &bull; {{ $leave->start_date?->format('d M, Y') }} – {{ $leave->end_date?->format('d M, Y') }}</td>
                <th>মোট দিন ও অবস্থা</th>
                <td><strong>{{ $leave->days_count }} দিন ({{ $leave->statusLabel() }})</strong></td>
            </tr>
            <tr>
                <th>বিষয়</th>
                <td colspan="3">{{ $leave->title }}</td>
            </tr>
            <tr>
                <th>বিস্তারিত কারণ</th>
                <td colspan="3">{{ $leave->reason }}</td>
            </tr>
            <tr>
                <th>কর্তৃপক্ষের মন্তব্য</th>
                <td colspan="3">{{ $leave->admin_remarks ?? 'কোনো মন্তব্য নেই' }}</td>
            </tr>
        </table>

        <div class="signatures">
            <div class="sig">
                <div class="sig-line"></div>
                <div>অভিভাবকের স্বাক্ষর</div>
            </div>
            <div class="sig">
                <div class="sig-line"></div>
                <div>শ্রেণি শিক্ষক / অনুমোদনকারী ({{ $leave->approved_by ?? 'অ্যাডমিন' }})</div>
            </div>
            <div class="sig">
                <div class="sig-line"></div>
                <div>অধ্যক্ষ / প্রধান শিক্ষক</div>
            </div>
        </div>
    </div>

    @else
    <div class="sheet">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="inst-sub">{{ $institution->address ?? '' }} | বছর: {{ $selectedYear }}</div>
            <div class="pill">শিক্ষার্থীদের ছুটির ইতিহাস রেজিস্টার</div>
        </div>
        <table>
            <thead>
                <tr>
                    <th>ক্রমিক</th>
                    <th>শিক্ষার্থী ও শ্রেণি</th>
                    <th>মাধ্যম</th>
                    <th>ধরন</th>
                    <th>সময়কাল</th>
                    <th>দিন</th>
                    <th>বিষয়</th>
                    <th>অবস্থা</th>
                </tr>
            </thead>
            <tbody>
                @forelse($leaves as $i => $l)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td><strong>{{ $l->student?->name ?? '-' }}</strong> ({{ $l->student?->academicClass?->name ?? '-' }}, রোল: {{ $l->student?->roll_number ?? '-' }})</td>
                    <td>{{ $l->appliedByLabel() }}</td>
                    <td>{{ $l->leaveTypeLabel() }}</td>
                    <td>{{ $l->start_date?->format('d M Y') }} – {{ $l->end_date?->format('d M Y') }}</td>
                    <td>{{ $l->days_count }}</td>
                    <td>{{ $l->title }}</td>
                    <td>{{ $l->statusLabel() }}</td>
                </tr>
                @empty
                <tr><td colspan="8" style="text-align:center;">কোনো ছুটির ইতিহাস পাওয়া যায়নি।</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @endif
</body>
</html>
