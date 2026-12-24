<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $academicClass->name }} — শ্রেণিভিত্তিক হিসাব বিবরণী | {{ $institution->name }}</title>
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
            max-width: 980px;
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
            max-width: 980px;
            margin: 0 auto 20px auto;
            background: #fff;
            border: 1.5px solid #cbd5e1;
            border-radius: 14px;
            padding: 24px;
        }
        .header {
            text-align: center;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }
        .inst-name { font-size: 21px; font-weight: 700; color: #064e3b; }
        .inst-sub { font-size: 12px; color: #475569; margin-top: 2px; }
        .pill {
            display: inline-block;
            margin-top: 8px;
            padding: 4px 16px;
            border-radius: 999px;
            background: #0f172a;
            color: #fff;
            font-weight: 700;
            font-size: 13px;
        }
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(6, 1fr);
            gap: 8px;
            margin-bottom: 16px;
        }
        .summary-box {
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 8px;
            text-align: center;
            background: #f8fafc;
        }
        .summary-box .label { font-size: 10px; color: #475569; font-weight: 600; }
        .summary-box .val { font-size: 14px; font-weight: 700; color: #0f172a; margin-top: 2px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; }
        th { background: #0f172a; color: #fff; font-weight: 700; font-size: 11px; }
        td.right, th.right { text-align: right; }
        td.center, th.center { text-align: center; }
        tr:nth-child(even) td { background: #f8fafc; }
        .totals-row td { background: #ecfdf5 !important; font-weight: 700; }
        .signatures {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 24px;
            margin-top: 38px;
        }
        .sig { text-align: center; }
        .sig-line { border-top: 1px solid #334155; width: 78%; margin: 0 auto 6px auto; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { border: none; border-radius: 0; padding: 8px; max-width: 100%; }
            @page { size: A4 portrait; margin: 10mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <strong>{{ $academicClass->name }} — শ্রেণিভিত্তিক হিসাবরক্ষণ প্রিন্ট</strong>
        <div style="display:flex; gap:8px;">
            <a href="{{ route('institution.fees-accounts.class', $academicClass) }}" class="btn btn-secondary">ফিরে যান</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">প্রিন্ট / PDF</button>
        </div>
    </div>

    <div class="sheet">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="inst-sub">
                EIIN: {{ $institution->eiin ?? 'N/A' }} &bull;
                শিক্ষাবর্ষ: {{ $activeYear?->name ?? date('Y') }} &bull;
                তারিখ: {{ now()->format('d/m/Y') }}
            </div>
            <div class="pill">শ্রেণিভিত্তিক হিসাব বিবরণী — {{ $academicClass->name }}</div>
        </div>

        <div class="summary-grid">
            <div class="summary-box">
                <div class="label">মোট শিক্ষার্থী</div>
                <div class="val">{{ $classSummary['total_students'] }} জন</div>
            </div>
            <div class="summary-box">
                <div class="label">পরিশোধিত</div>
                <div class="val" style="color:#047857;">{{ $classSummary['paid_students_count'] }} জন</div>
            </div>
            <div class="summary-box">
                <div class="label">বকেয়া শিক্ষার্থী</div>
                <div class="val" style="color:#b91c1c;">{{ $classSummary['due_students_count'] }} জন</div>
            </div>
            <div class="summary-box">
                <div class="label">মোট ধার্য</div>
                <div class="val">৳ {{ number_format($classSummary['total_billed'], 0) }}</div>
            </div>
            <div class="summary-box">
                <div class="label">মোট আদায়</div>
                <div class="val" style="color:#047857;">৳ {{ number_format($classSummary['total_paid'], 0) }}</div>
            </div>
            <div class="summary-box">
                <div class="label">মোট বকেয়া</div>
                <div class="val" style="color:#b91c1c;">৳ {{ number_format($classSummary['total_due'], 0) }}</div>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th class="center" style="width:7%;">রোল</th>
                    <th style="width:26%;">শিক্ষার্থীর নাম</th>
                    <th style="width:14%;">ভর্তি নং</th>
                    <th class="right" style="width:11%;">মোট ধার্য (৳)</th>
                    <th class="right" style="width:11%;">মোট জমা (৳)</th>
                    <th class="right" style="width:11%;">বকেয়া (৳)</th>
                    <th class="right" style="width:9%;">অগ্রিম (৳)</th>
                    <th class="center" style="width:11%;">অবস্থা</th>
                </tr>
            </thead>
            <tbody>
                @forelse($studentLedgers as $row)
                @php
                    $st = $row['student'];
                    $sum = $row['summary'];
                    $state = $row['payment_state'];
                    $stateLabel = match ($state) {
                        'paid' => 'পরিশোধিত',
                        'advance' => 'অগ্রিম জমা',
                        'partial' => 'আংশিক',
                        'unpaid' => 'বকেয়া',
                        default => 'ফি নেই',
                    };
                @endphp
                <tr>
                    <td class="center"><strong>{{ $st->roll_number }}</strong></td>
                    <td><strong>{{ $st->name }}</strong></td>
                    <td style="font-family:monospace;">{{ $st->admission_number }}</td>
                    <td class="right">{{ number_format($sum['total_billed'], 0) }}</td>
                    <td class="right" style="color:#047857; font-weight:700;">{{ number_format($sum['total_paid'], 0) }}</td>
                    <td class="right" style="color:#b91c1c; font-weight:700;">{{ number_format($sum['total_due'], 0) }}</td>
                    <td class="right">{{ number_format($sum['advance_balance'], 0) }}</td>
                    <td class="center">{{ $stateLabel }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="center">এই শ্রেণিতে কোনো শিক্ষার্থী পাওয়া যায়নি।</td>
                </tr>
                @endforelse
                <tr class="totals-row">
                    <td colspan="3">সর্বমোট ({{ $classSummary['total_students'] }} জন শিক্ষার্থী • আদায়ের হার: {{ $classSummary['collection_rate'] }}%)</td>
                    <td class="right">৳ {{ number_format($classSummary['total_billed'], 0) }}</td>
                    <td class="right">৳ {{ number_format($classSummary['total_paid'], 0) }}</td>
                    <td class="right">৳ {{ number_format($classSummary['total_due'], 0) }}</td>
                    <td class="right">৳ {{ number_format($classSummary['total_advance'], 0) }}</td>
                    <td class="center">—</td>
                </tr>
            </tbody>
        </table>

        <div class="signatures">
            <div class="sig"><div class="sig-line"></div><strong>শ্রেণি শিক্ষক</strong></div>
            <div class="sig"><div class="sig-line"></div><strong>হিসাবরক্ষক</strong></div>
            <div class="sig"><div class="sig-line"></div><strong>অধ্যক্ষ / প্রধান শিক্ষক</strong></div>
        </div>
    </div>
</body>
</html>
