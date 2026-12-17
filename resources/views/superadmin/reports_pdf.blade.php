<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>National Statistics &amp; Reports ({{ $report['filters']['year'] }}) | ই-শিক্ষা বাংলাদেশ</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Hind Siliguri', 'Plus Jakarta Sans', sans-serif;
            background: #f1f5f9;
            color: #0f172a;
            padding: 20px;
            font-size: 12px;
            line-height: 1.5;
        }
        .no-print-bar {
            max-width: 960px;
            margin: 0 auto 16px auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #ffffff;
            padding: 12px 18px;
            border-radius: 12px;
            border: 1px solid #cbd5e1;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            border: none;
        }
        .btn-pdf { background: #059669; color: #ffffff; }
        .btn-back { background: #e2e8f0; color: #0f172a; }
        .sheet {
            max-width: 960px;
            margin: 0 auto;
            background: #ffffff;
            padding: 28px 32px;
            border-radius: 12px;
            border: 1px solid #cbd5e1;
        }
        .header {
            border-bottom: 2px solid #047857;
            padding-bottom: 14px;
            margin-bottom: 18px;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
        }
        .header h1 { font-size: 20px; color: #064e3b; }
        .header p { font-size: 11px; color: #475569; margin-top: 2px; }
        .meta { text-align: right; font-size: 11px; color: #475569; }
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 10px;
            margin-bottom: 20px;
        }
        .kpi-card {
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 10px 12px;
            background: #f8fafc;
        }
        .kpi-card .label { font-size: 10px; color: #475569; font-weight: 600; }
        .kpi-card .value { font-size: 18px; font-weight: 700; color: #0f172a; margin-top: 2px; }
        .kpi-card .sub { font-size: 10px; color: #64748b; }
        h2 {
            font-size: 14px;
            color: #065f46;
            margin: 18px 0 8px 0;
            padding-bottom: 4px;
            border-bottom: 1px solid #e2e8f0;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
            font-size: 11px;
        }
        th, td {
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
            text-align: left;
        }
        th {
            background: #ecfdf5;
            color: #065f46;
            font-weight: 700;
        }
        td.num, th.num { text-align: right; }
        .footer {
            margin-top: 20px;
            padding-top: 10px;
            border-top: 1px solid #cbd5e1;
            display: flex;
            justify-content: space-between;
            font-size: 10px;
            color: #64748b;
        }
        @media print {
            body { background: #ffffff; padding: 0; }
            .no-print-bar { display: none !important; }
            .sheet { border: none; border-radius: 0; padding: 10px; max-width: 100%; }
            @page { size: A4 portrait; margin: 12mm; }
        }
    </style>
</head>
<body>
@php
    $summary = $report['summary'];
    $filters = $report['filters'];
@endphp

<div class="no-print-bar">
    <a href="{{ route('super-admin.reports', array_filter($filters)) }}" class="btn btn-back">← রিপোর্ট প্যানেলে ফিরে যান</a>
    <div style="display:flex; gap:8px;">
        <button type="button" onclick="window.print()" class="btn btn-pdf">PDF ডাউনলোড / প্রিন্ট করুন</button>
    </div>
</div>

<div class="sheet">
    <div class="header">
        <div>
            <h1>ই-শিক্ষা বাংলাদেশ — National Statistics &amp; Reports</h1>
            <p>মোট প্রতিষ্ঠান, শিক্ষার্থী ও শিক্ষক, বিভাগ-জেলাভিত্তিক, সরকারি-বেসরকারি এবং মাসিক ও বার্ষিক পরিসংখ্যান</p>
        </div>
        <div class="meta">
            <div><strong>রিপোর্ট বছর:</strong> {{ $filters['year'] }} ({{ $filters['month_label'] }})</div>
            <div><strong>বিভাগ:</strong> {{ $filters['division'] ?? 'সকল বিভাগ' }}</div>
            <div><strong>তৈরির সময়:</strong> {{ $report['generated_at']->format('d M Y, h:i A') }}</div>
        </div>
    </div>

    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="label">মোট প্রতিষ্ঠান</div>
            <div class="value">{{ number_format($summary['total_institutions']) }}</div>
            <div class="sub">সক্রিয়: {{ $summary['active_institutions'] }}</div>
        </div>
        <div class="kpi-card">
            <div class="label">মোট শিক্ষার্থী</div>
            <div class="value">{{ number_format($summary['total_students']) }}</div>
            <div class="sub">অভিভাবক: {{ $summary['total_guardians'] }}</div>
        </div>
        <div class="kpi-card">
            <div class="label">মোট শিক্ষক</div>
            <div class="value">{{ number_format($summary['total_teachers']) }}</div>
            <div class="sub">নিবন্ধিত শিক্ষক</div>
        </div>
        <div class="kpi-card">
            <div class="label">সরকারি প্রতিষ্ঠান</div>
            <div class="value">{{ number_format($summary['government']['institutions']) }}</div>
            <div class="sub">{{ $summary['government']['share_percent'] }}%</div>
        </div>
        <div class="kpi-card">
            <div class="label">বেসরকারি প্রতিষ্ঠান</div>
            <div class="value">{{ number_format($summary['private']['institutions']) }}</div>
            <div class="sub">{{ $summary['private']['share_percent'] }}%</div>
        </div>
    </div>

    <h2>১. সরকারি ও বেসরকারি প্রতিষ্ঠানের ধরনভিত্তিক হিসাব</h2>
    <table>
        <thead>
            <tr>
                <th>প্রতিষ্ঠানের ধরন</th>
                <th class="num">সরকারি</th>
                <th class="num">বেসরকারি</th>
                <th class="num">মোট প্রতিষ্ঠান</th>
                <th class="num">শিক্ষার্থী</th>
                <th class="num">শিক্ষক</th>
            </tr>
        </thead>
        <tbody>
            @foreach($report['ownership_by_type'] as $row)
            <tr>
                <td>{{ $row['label'] }}</td>
                <td class="num">{{ number_format($row['government']) }}</td>
                <td class="num">{{ number_format($row['private']) }}</td>
                <td class="num"><strong>{{ number_format($row['total']) }}</strong></td>
                <td class="num">{{ number_format($row['students']) }}</td>
                <td class="num">{{ number_format($row['teachers']) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <h2>২. বিভাগভিত্তিক প্রতিষ্ঠানের হিসাব</h2>
    <table>
        <thead>
            <tr>
                <th>বিভাগ</th>
                <th class="num">মোট প্রতিষ্ঠান</th>
                <th class="num">সরকারি</th>
                <th class="num">বেসরকারি</th>
                <th class="num">সক্রিয়</th>
                <th class="num">শিক্ষার্থী</th>
                <th class="num">শিক্ষক</th>
                <th class="num">অংশ (%)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($report['division_breakdown'] as $div)
            <tr>
                <td>{{ $div['label'] }} ({{ $div['division'] }})</td>
                <td class="num"><strong>{{ number_format($div['total']) }}</strong></td>
                <td class="num">{{ number_format($div['government']) }}</td>
                <td class="num">{{ number_format($div['private']) }}</td>
                <td class="num">{{ number_format($div['active']) }}</td>
                <td class="num">{{ number_format($div['students']) }}</td>
                <td class="num">{{ number_format($div['teachers']) }}</td>
                <td class="num">{{ $div['share_percent'] }}%</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <h2>৩. জেলাভিত্তিক প্রতিষ্ঠানের হিসাব</h2>
    <table>
        <thead>
            <tr>
                <th>জেলা</th>
                <th>বিভাগ</th>
                <th class="num">মোট প্রতিষ্ঠান</th>
                <th class="num">সরকারি</th>
                <th class="num">বেসরকারি</th>
                <th class="num">শিক্ষার্থী</th>
                <th class="num">শিক্ষক</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['district_breakdown'] as $dist)
            <tr>
                <td>{{ $dist['district'] }}</td>
                <td>{{ $dist['division_label'] }}</td>
                <td class="num"><strong>{{ number_format($dist['total']) }}</strong></td>
                <td class="num">{{ number_format($dist['government']) }}</td>
                <td class="num">{{ number_format($dist['private']) }}</td>
                <td class="num">{{ number_format($dist['students']) }}</td>
                <td class="num">{{ number_format($dist['teachers']) }}</td>
            </tr>
            @empty
            <tr><td colspan="7" style="text-align:center;">কোনো তথ্য পাওয়া যায়নি।</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>৪. মাসিক রিপোর্ট ({{ $filters['year'] }})</h2>
    <table>
        <thead>
            <tr>
                <th>মাস</th>
                <th class="num">নতুন প্রতিষ্ঠান</th>
                <th class="num">নতুন শিক্ষার্থী</th>
                <th class="num">নতুন শিক্ষক</th>
                <th class="num">যাচাইকৃত আয় (৳)</th>
                <th class="num">অভিযোগ (গৃহীত / সমাধান)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($report['monthly_report'] as $m)
            <tr>
                <td>{{ $m['label'] }} {{ $filters['year'] }}</td>
                <td class="num">{{ number_format($m['institutions_added']) }}</td>
                <td class="num">{{ number_format($m['students_added']) }}</td>
                <td class="num">{{ number_format($m['teachers_added']) }}</td>
                <td class="num">৳{{ number_format($m['verified_revenue']) }}</td>
                <td class="num">{{ $m['complaints_received'] }} / {{ $m['complaints_resolved'] }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <h2>৫. বার্ষিক রিপোর্ট (বছরভিত্তিক তুলনা)</h2>
    <table>
        <thead>
            <tr>
                <th>বছর</th>
                <th class="num">নতুন প্রতিষ্ঠান</th>
                <th class="num">ক্রমপুঞ্জিত মোট প্রতিষ্ঠান</th>
                <th class="num">নতুন শিক্ষার্থী</th>
                <th class="num">নতুন শিক্ষক</th>
                <th class="num">বার্ষিক যাচাইকৃত আয় (৳)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($report['annual_report'] as $yr)
            <tr>
                <td><strong>{{ $yr['year'] }}</strong></td>
                <td class="num">{{ number_format($yr['institutions_added']) }}</td>
                <td class="num">{{ number_format($yr['cumulative_institutions']) }}</td>
                <td class="num">{{ number_format($yr['students_added']) }}</td>
                <td class="num">{{ number_format($yr['teachers_added']) }}</td>
                <td class="num">৳{{ number_format($yr['verified_revenue']) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <div class="footer">
        <span>eShikkha Bangladesh — National Education Command Center</span>
        <span>স্বয়ংক্রিয়ভাবে প্রস্তুতকৃত অফিসিয়াল পরিসংখ্যান রিপোর্ট</span>
    </div>
</div>

@if(!empty($autoPrint))
<script>
    window.addEventListener('load', function () {
        setTimeout(function () { window.print(); }, 350);
    });
</script>
@endif
</body>
</html>
