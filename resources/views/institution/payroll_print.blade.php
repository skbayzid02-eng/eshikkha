<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        @if($mode === 'sheet')
            মাসিক বেতন শিট — {{ $monthLabel }}
        @else
            শিক্ষক পে-স্লিপ — {{ $monthLabel }}
        @endif
        | {{ $institution->name }}
    </title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Hind Siliguri', sans-serif;
            background: #f1f5f9;
            color: #0f172a;
            padding: 20px;
            font-size: 12px;
        }
        .toolbar {
            max-width: {{ $mode === 'sheet' ? '1160px' : '860px' }};
            margin: 0 auto 16px auto;
            background: #fff;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            padding: 12px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .btn {
            border: none;
            border-radius: 8px;
            padding: 8px 16px;
            font-family: inherit;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
        }
        .btn-primary { background: #059669; color: #fff; }
        .btn-secondary { background: #e2e8f0; color: #334155; }
        .sheet {
            max-width: {{ $mode === 'sheet' ? '1160px' : '860px' }};
            margin: 0 auto 22px auto;
            background: #fff;
            border: 1.5px solid #cbd5e1;
            border-radius: 14px;
            padding: 26px;
        }
        .header {
            text-align: center;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 12px;
            margin-bottom: 16px;
        }
        .inst-name { font-size: 22px; font-weight: 700; color: #064e3b; }
        .inst-sub { font-size: 12px; color: #475569; margin-top: 2px; }
        .pill {
            display: inline-block;
            margin-top: 8px;
            padding: 4px 18px;
            border-radius: 999px;
            background: #0f172a;
            color: #fff;
            font-weight: 700;
            font-size: 13px;
        }
        table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: right; }
        th { background: #0f172a; color: #fff; font-weight: 700; font-size: 11px; text-align: center; }
        td.left, th.left { text-align: left; }
        td.center { text-align: center; }
        tr:nth-child(even) td { background: #f8fafc; }
        .totals-row td { background: #ecfdf5 !important; font-weight: 700; color: #064e3b; }
        .split-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px; }
        .net-box {
            background: #ecfdf5;
            border: 2px solid #059669;
            border-radius: 10px;
            padding: 12px 18px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 18px;
        }
        .signatures {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 24px;
            margin-top: 40px;
        }
        .sig { text-align: center; }
        .sig-line { border-top: 1px solid #334155; width: 78%; margin: 0 auto 6px auto; }
        .page-break { page-break-after: always; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { border: none; border-radius: 0; padding: 8px; max-width: 100%; margin: 0; }
            @page { size: A4 {{ $mode === 'sheet' ? 'landscape' : 'portrait' }}; margin: 10mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <strong>ই-শিক্ষা শিক্ষক পে-রোল প্রিন্ট — {{ $monthLabel }}</strong>
        <div style="display:flex; gap:8px;">
            <a href="{{ route('institution.payroll', ['month' => $selectedMonth]) }}" class="btn btn-secondary">ফিরে যান</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">প্রিন্ট / PDF সংরক্ষণ</button>
        </div>
    </div>

    @if($mode === 'sheet')
    <div class="sheet">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="inst-sub">EIIN: {{ $institution->eiin ?? 'N/A' }} &bull; {{ $institution->address ?? $institution->district }} &bull; প্রিন্ট: {{ now()->format('d M, Y') }}</div>
            <div class="pill">মাসিক বেতন শিট (Salary Register) — {{ $monthLabel }}</div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>ক্রম</th>
                    <th class="left">শিক্ষকের নাম ও পদবি</th>
                    <th>মূল বেতন</th>
                    <th>বাড়ি ভাড়া</th>
                    <th>চিকিৎসা ও অন্যান্য</th>
                    <th>বোনাস</th>
                    <th>মোট গ্রস</th>
                    <th>মোট কর্তন</th>
                    <th>নিট প্রদেয়</th>
                    <th>অবস্থা</th>
                    <th>গ্রহীতার স্বাক্ষর</th>
                </tr>
            </thead>
            <tbody>
                @forelse($payrolls as $i => $p)
                <tr>
                    <td class="center">{{ $i + 1 }}</td>
                    <td class="left">
                        <strong>{{ $p->teacher?->name }}</strong>
                        <div style="font-size:10px; color:#64748b;">{{ $p->teacher?->designation ?? 'শিক্ষক' }} ({{ $p->payslip_no }})</div>
                    </td>
                    <td>৳{{ number_format((float) $p->basic_salary, 0) }}</td>
                    <td>৳{{ number_format((float) $p->house_rent_allowance, 0) }}</td>
                    <td>৳{{ number_format((float) $p->medical_allowance + (float) $p->transport_allowance + (float) $p->other_allowance, 0) }}</td>
                    <td>৳{{ number_format((float) $p->bonus_amount, 0) }}</td>
                    <td><strong>৳{{ number_format((float) $p->gross_salary, 0) }}</strong></td>
                    <td style="color:#b91c1c;">৳{{ number_format((float) $p->total_deduction, 0) }}</td>
                    <td><strong>৳{{ number_format((float) $p->net_salary, 0) }}</strong></td>
                    <td class="center">{{ $p->payment_status === 'paid' ? 'পরিশোধিত' : 'বকেয়া' }}</td>
                    <td style="width:110px;"></td>
                </tr>
                @empty
                <tr><td colspan="11" class="center">এই মাসের কোনো পে-রোল রেকর্ড পাওয়া যায়নি।</td></tr>
                @endforelse
                @if($payrolls->isNotEmpty())
                <tr class="totals-row">
                    <td colspan="2" class="left">সর্বমোট ({{ $payrolls->count() }} জন)</td>
                    <td>৳{{ number_format((float) $payrolls->sum('basic_salary'), 0) }}</td>
                    <td>৳{{ number_format((float) $payrolls->sum('house_rent_allowance'), 0) }}</td>
                    <td>৳{{ number_format((float) $payrolls->sum('medical_allowance') + (float) $payrolls->sum('transport_allowance') + (float) $payrolls->sum('other_allowance'), 0) }}</td>
                    <td>৳{{ number_format((float) $payrolls->sum('bonus_amount'), 0) }}</td>
                    <td>৳{{ number_format((float) $payrolls->sum('gross_salary'), 0) }}</td>
                    <td>৳{{ number_format((float) $payrolls->sum('total_deduction'), 0) }}</td>
                    <td>৳{{ number_format((float) $payrolls->sum('net_salary'), 0) }}</td>
                    <td colspan="2" class="center">পরিশোধিত: ৳{{ number_format((float) $payrolls->sum('paid_amount'), 0) }}</td>
                </tr>
                @endif
            </tbody>
        </table>

        <div class="signatures">
            <div class="sig"><div class="sig-line"></div><strong>হিসাবরক্ষক</strong></div>
            <div class="sig"><div class="sig-line"></div><strong>অধ্যক্ষ / প্রধান শিক্ষক</strong></div>
            <div class="sig"><div class="sig-line"></div><strong>সভাপতি / গভর্নিং বডি</strong></div>
        </div>
    </div>

    @else
    @forelse($payrolls as $idx => $p)
    <div class="sheet {{ $idx + 1 < $payrolls->count() ? 'page-break' : '' }}">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="inst-sub">EIIN: {{ $institution->eiin ?? 'N/A' }} &bull; {{ $institution->address ?? $institution->district }}</div>
            <div class="pill">বেতন স্লিপ (PAYSLIP) — {{ $p->month_label }}</div>
        </div>

        <table>
            <tr>
                <th class="left" style="width:20%;">শিক্ষকের নাম</th>
                <td class="left" style="width:30%;"><strong>{{ $p->teacher?->name }}</strong></td>
                <th class="left" style="width:20%;">পে-স্লিপ নম্বর</th>
                <td class="left" style="width:30%; font-family:monospace;"><strong>{{ $p->payslip_no }}</strong></td>
            </tr>
            <tr>
                <th class="left">পদবি ও বিভাগ</th>
                <td class="left">{{ $p->teacher?->designation ?? 'শিক্ষক' }} {{ $p->teacher?->department ? "({$p->teacher->department})" : '' }}</td>
                <th class="left">পরিশোধের মাধ্যম</th>
                <td class="left">{{ strtoupper($p->payment_method) }} {{ $p->transaction_ref ? "({$p->transaction_ref})" : '' }}</td>
            </tr>
            <tr>
                <th class="left">অবস্থা</th>
                <td class="left"><strong>{{ $p->payment_status === 'paid' ? 'পরিশোধিত (PAID)' : ($p->payment_status === 'partial' ? 'আংশিক পরিশোধিত' : 'বকেয়া (UNPAID)') }}</strong></td>
                <th class="left">পরিশোধের তারিখ</th>
                <td class="left">{{ $p->paid_at ? $p->paid_at->format('d M, Y h:i A') : '—' }}</td>
            </tr>
        </table>

        <div class="split-grid">
            <table>
                <thead><tr><th class="left">আয় / ভাতাসমূহ (Earnings)</th><th>টাকা (৳)</th></tr></thead>
                <tbody>
                    <tr><td class="left">মূল বেতন (Basic)</td><td>{{ number_format((float) $p->basic_salary, 2) }}</td></tr>
                    <tr><td class="left">বাড়ি ভাড়া ভাতা</td><td>{{ number_format((float) $p->house_rent_allowance, 2) }}</td></tr>
                    <tr><td class="left">চিকিৎসা ভাতা</td><td>{{ number_format((float) $p->medical_allowance, 2) }}</td></tr>
                    <tr><td class="left">যাতায়াত ভাতা</td><td>{{ number_format((float) $p->transport_allowance, 2) }}</td></tr>
                    <tr><td class="left">অন্যান্য ভাতা</td><td>{{ number_format((float) $p->other_allowance, 2) }}</td></tr>
                    <tr><td class="left">উৎসব বোনাস / ওভারটাইম</td><td>{{ number_format((float) $p->bonus_amount, 2) }}</td></tr>
                    <tr class="totals-row"><td class="left">মোট প্রাপ্য (Gross)</td><td>৳ {{ number_format((float) $p->gross_salary, 2) }}</td></tr>
                </tbody>
            </table>

            <table>
                <thead><tr><th class="left">কর্তনসমূহ (Deductions)</th><th>টাকা (৳)</th></tr></thead>
                <tbody>
                    <tr><td class="left">প্রভিডেন্ট ফান্ড / কল্যাণ ট্রাস্ট</td><td>{{ number_format((float) $p->provident_fund_deduction, 2) }}</td></tr>
                    <tr><td class="left">আয়কর (Income Tax)</td><td>{{ number_format((float) $p->tax_deduction, 2) }}</td></tr>
                    <tr><td class="left">অনুপস্থিতি কর্তন ({{ $p->absent_days }} দিন)</td><td>{{ number_format((float) $p->absent_deduction, 2) }}</td></tr>
                    <tr><td class="left">অগ্রিম বেতন সমন্বয়</td><td>{{ number_format((float) $p->advance_deduction, 2) }}</td></tr>
                    <tr><td class="left">&nbsp;</td><td>&nbsp;</td></tr>
                    <tr><td class="left">&nbsp;</td><td>&nbsp;</td></tr>
                    <tr class="totals-row"><td class="left">মোট কর্তন (Deductions)</td><td>৳ {{ number_format((float) $p->total_deduction, 2) }}</td></tr>
                </tbody>
            </table>
        </div>

        <div class="net-box">
            <div>
                <div style="font-size:11px; color:#047857; font-weight:700;">সর্বমোট নিট প্রদেয় বেতন (Net Payable Salary)</div>
                @if($p->remarks)<div style="font-size:11px; color:#475569; margin-top:2px;">মন্তব্য: {{ $p->remarks }}</div>@endif
            </div>
            <div style="font-size:22px; font-weight:700; color:#065f46;">৳ {{ number_format((float) $p->net_salary, 2) }}</div>
        </div>

        <div class="signatures">
            <div class="sig"><div class="sig-line"></div><strong>শিক্ষকের স্বাক্ষর</strong></div>
            <div class="sig"><div class="sig-line"></div><strong>হিসাবরক্ষক</strong></div>
            <div class="sig"><div class="sig-line"></div><strong>অধ্যক্ষ / প্রধান শিক্ষক</strong></div>
        </div>
    </div>
    @empty
    <div class="sheet" style="text-align:center;">কোনো পে-স্লিপ পাওয়া যায়নি।</div>
    @endforelse
    @endif
</body>
</html>
