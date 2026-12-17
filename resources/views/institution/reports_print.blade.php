<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $reportTitle }} | {{ $institution->name }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Hind Siliguri', sans-serif; background: #f1f5f9; color: #0f172a; padding: 20px; font-size: 12px; }
        .toolbar { max-width: 980px; margin: 0 auto 16px auto; background: #fff; border: 1px solid #cbd5e1; border-radius: 12px; padding: 12px 18px; display: flex; align-items: center; justify-content: space-between; }
        .btn { border: none; border-radius: 8px; padding: 8px 16px; font-family: inherit; font-size: 13px; font-weight: 700; cursor: pointer; text-decoration: none; }
        .btn-primary { background: #dc2626; color: #fff; }
        .btn-secondary { background: #e2e8f0; color: #334155; }
        .sheet { max-width: 980px; margin: 0 auto 20px auto; background: #fff; border: 1.5px solid #cbd5e1; border-radius: 14px; padding: 28px; }
        .header { text-align: center; border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 18px; }
        .inst-name { font-size: 22px; font-weight: 700; color: #064e3b; }
        .inst-sub { font-size: 12px; color: #475569; margin-top: 2px; }
        .pill { display: inline-block; margin-top: 8px; padding: 4px 16px; border-radius: 999px; background: #0f172a; color: #fff; font-weight: 700; font-size: 13px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; }
        th { background: #0f172a; color: #fff; font-weight: 700; font-size: 11px; }
        tr:nth-child(even) td { background: #f8fafc; }
        .signatures { display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px; margin-top: 44px; }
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
        <strong>{{ $reportTitle }} — PDF / প্রিন্ট</strong>
        <div style="display:flex; gap:8px;">
            <a href="{{ route('institution.reports', ['tab' => $activeTab]) }}" class="btn btn-secondary">ফিরে যান</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">PDF সেভ / প্রিন্ট</button>
        </div>
    </div>

    <div class="sheet">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="inst-sub">{{ $institution->address ?? '' }} @if($institution->eiin) | EIIN: {{ $institution->eiin }} @endif | রিপোর্ট তারিখ: {{ now()->format('d M, Y') }}</div>
            <div class="pill">{{ $reportTitle }}</div>
        </div>

        @if($activeTab === 'student_attendance')
        <table>
            <thead><tr><th>শিক্ষার্থী</th><th>শ্রেণি ও রোল</th><th>মোট দিন</th><th>উপস্থিত</th><th>অনুপস্থিত</th><th>বিলম্ব</th><th>ছুটি</th><th>হার</th></tr></thead>
            <tbody>
                @forelse($studentAttendanceRows as $r)
                <tr>
                    <td><strong>{{ $r['student']->name }}</strong></td>
                    <td>{{ $r['student']->academicClass?->name ?? '-' }} ({{ $r['student']->roll_number }})</td>
                    <td>{{ $r['total'] }}</td><td>{{ $r['present'] }}</td><td>{{ $r['absent'] }}</td><td>{{ $r['late'] }}</td><td>{{ $r['leave'] }}</td>
                    <td><strong>{{ $r['rate'] }}%</strong></td>
                </tr>
                @empty
                <tr><td colspan="8" style="text-align:center;">কোনো তথ্য নেই।</td></tr>
                @endforelse
            </tbody>
        </table>
        @elseif($activeTab === 'teacher_attendance')
        <table>
            <thead><tr><th>শিক্ষক / স্টাফ</th><th>পদবি</th><th>মোট দিন</th><th>উপস্থিত</th><th>অনুপস্থিত</th><th>বিলম্ব</th><th>ছুটি</th><th>হার</th></tr></thead>
            <tbody>
                @forelse($teacherAttendanceRows as $r)
                <tr>
                    <td><strong>{{ $r['teacher']->name }}</strong></td>
                    <td>{{ $r['teacher']->designation ?? '-' }}</td>
                    <td>{{ $r['total'] }}</td><td>{{ $r['present'] }}</td><td>{{ $r['absent'] }}</td><td>{{ $r['late'] }}</td><td>{{ $r['leave'] }}</td>
                    <td><strong>{{ $r['rate'] }}%</strong></td>
                </tr>
                @empty
                <tr><td colspan="8" style="text-align:center;">কোনো তথ্য নেই।</td></tr>
                @endforelse
            </tbody>
        </table>
        @elseif($activeTab === 'exam_results')
        <table>
            <thead><tr><th>মেধাক্রম</th><th>শিক্ষার্থী</th><th>শ্রেণি ও রোল</th><th>পরীক্ষা</th><th>প্রাপ্ত / পূর্ণমান</th><th>GPA</th><th>গ্রেড</th><th>ফলাফল</th></tr></thead>
            <tbody>
                @forelse($examResultRows as $r)
                <tr>
                    <td>#{{ $r['rank'] }}</td>
                    <td><strong>{{ $r['student_name'] }}</strong></td>
                    <td>{{ $r['class_name'] }} ({{ $r['roll_number'] }})</td>
                    <td>{{ $r['exam_name'] }}</td>
                    <td>{{ $r['obtained_marks'] }} / {{ $r['total_marks'] }}</td>
                    <td>{{ number_format($r['gpa'], 2) }}</td>
                    <td><strong>{{ $r['grade'] }}</strong></td>
                    <td>{{ $r['status'] === 'passed' ? 'উত্তীর্ণ' : 'অনুত্তীর্ণ' }}</td>
                </tr>
                @empty
                <tr><td colspan="8" style="text-align:center;">কোনো তথ্য নেই।</td></tr>
                @endforelse
            </tbody>
        </table>
        @elseif($activeTab === 'fee_collection')
        <table>
            <thead><tr><th>ইনভয়েস নং</th><th>শিক্ষার্থী</th><th>বিবরণ</th><th>মোট ফি</th><th>পরিশোধিত</th><th>বকেয়া</th><th>অবস্থা</th></tr></thead>
            <tbody>
                @forelse($fees as $f)
                <tr>
                    <td>{{ $f->invoice_no }}</td>
                    <td><strong>{{ $f->student?->name ?? '-' }}</strong></td>
                    <td>{{ $f->title }}</td>
                    <td>৳{{ number_format((float)$f->amount, 0) }}</td>
                    <td>৳{{ number_format((float)$f->paid_amount, 0) }}</td>
                    <td>৳{{ number_format(max(0.0, (float)$f->amount - (float)$f->paid_amount), 0) }}</td>
                    <td>{{ $f->status }}</td>
                </tr>
                @empty
                <tr><td colspan="7" style="text-align:center;">কোনো তথ্য নেই।</td></tr>
                @endforelse
            </tbody>
        </table>
        @else
        <table>
            <thead><tr><th>পে-স্লিপ নং</th><th>শিক্ষক / স্টাফ</th><th>মাস</th><th>মোট বেতন</th><th>কর্তন</th><th>নিট বেতন</th><th>অবস্থা</th></tr></thead>
            <tbody>
                @forelse($payrolls as $p)
                <tr>
                    <td>{{ $p->payslip_no ?? '-' }}</td>
                    <td><strong>{{ $p->teacher?->name ?? '-' }}</strong></td>
                    <td>{{ $p->month_label ?? $p->payroll_month }}</td>
                    <td>৳{{ number_format((float)$p->gross_salary, 0) }}</td>
                    <td>৳{{ number_format((float)$p->total_deduction, 0) }}</td>
                    <td><strong>৳{{ number_format((float)$p->net_salary, 0) }}</strong></td>
                    <td>{{ $p->payment_status }}</td>
                </tr>
                @empty
                <tr><td colspan="7" style="text-align:center;">কোনো তথ্য নেই।</td></tr>
                @endforelse
            </tbody>
        </table>
        @endif

        <div class="signatures">
            <div class="sig"><div class="sig-line"></div><div>প্রস্তুতকারী</div></div>
            <div class="sig"><div class="sig-line"></div><div>হিসাব / একাডেমিক ইনচার্জ</div></div>
            <div class="sig"><div class="sig-line"></div><div>অধ্যক্ষ / প্রধান শিক্ষক</div></div>
        </div>
    </div>
</body>
</html>
