<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        @if($mode === 'tabulation')
            ট্যাবুলেশন শিট — {{ $exam->title }}
        @elseif($mode === 'merit')
            মেধাতালিকা — {{ $exam->title }}
        @else
            একাডেমিক ট্রান্সক্রিপ্ট / মার্কশিট — {{ $exam->title }}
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
            max-width: {{ $mode === 'tabulation' ? '1200px' : '900px' }};
            margin: 0 auto 16px auto;
            background: #fff;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            padding: 12px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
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
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-primary { background: #059669; color: #fff; }
        .btn-secondary { background: #e2e8f0; color: #334155; }
        .sheet {
            max-width: {{ $mode === 'tabulation' ? '1200px' : '900px' }};
            margin: 0 auto 24px auto;
            background: #fff;
            border: 1.5px solid #cbd5e1;
            border-radius: 14px;
            padding: 28px;
        }
        .inst-header {
            text-align: center;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 14px;
            margin-bottom: 18px;
        }
        .inst-name { font-size: 22px; font-weight: 700; color: #064e3b; }
        .inst-sub { font-size: 12px; color: #475569; margin-top: 2px; }
        .doc-pill {
            display: inline-block;
            margin-top: 8px;
            padding: 4px 16px;
            border-radius: 999px;
            background: #0f172a;
            color: #fff;
            font-weight: 700;
            font-size: 13px;
        }
        .meta-bar {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            gap: 10px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 10px 14px;
            margin-bottom: 16px;
            font-size: 12px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        th, td {
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
            text-align: center;
        }
        th {
            background: #0f172a;
            color: #fff;
            font-weight: 700;
            font-size: 11px;
        }
        td.left, th.left { text-align: left; }
        tr:nth-child(even) td { background: #f8fafc; }
        .badge-pass {
            background: #dcfce7;
            color: #166534;
            padding: 2px 7px;
            border-radius: 4px;
            font-weight: 700;
            font-size: 11px;
        }
        .badge-fail {
            background: #fee2e2;
            color: #991b1b;
            padding: 2px 7px;
            border-radius: 4px;
            font-weight: 700;
            font-size: 11px;
        }
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            margin-bottom: 18px;
        }
        .summary-box {
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 10px;
            text-align: center;
            background: #f8fafc;
        }
        .summary-box .lbl { font-size: 11px; color: #64748b; }
        .summary-box .val { font-size: 18px; font-weight: 700; color: #0f172a; margin-top: 2px; }
        .signatures {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 24px;
            margin-top: 42px;
        }
        .sig-item { text-align: center; }
        .sig-line {
            border-top: 1px solid #334155;
            width: 78%;
            margin: 0 auto 6px auto;
        }
        .sig-label { font-size: 12px; font-weight: 700; color: #1e293b; }
        .page-break { page-break-after: always; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { border: none; border-radius: 0; padding: 8px; max-width: 100%; margin: 0; }
            @page {
                size: A4 {{ $mode === 'tabulation' ? 'landscape' : 'portrait' }};
                margin: 10mm;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div>
            <strong>ই-শিক্ষা রেজাল্ট ইঞ্জিন প্রিন্ট ভিউ</strong> &bull;
            <span>{{ $exam->title }} ({{ $exam->academicClass?->name }})</span>
        </div>
        <div style="display:flex; gap:8px;">
            <a href="{{ route('institution.result-engine', ['exam_id' => $exam->id]) }}" class="btn btn-secondary">ফিরে যান</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">প্রিন্ট / PDF সংরক্ষণ</button>
        </div>
    </div>

    @if($mode === 'tabulation')
    <div class="sheet">
        <div class="inst-header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="inst-sub">EIIN: {{ $institution->eiin ?? 'N/A' }} &bull; {{ $institution->address ?? $institution->district }}</div>
            <div class="doc-pill">ট্যাবুলেশন শিট (Tabulation Sheet)</div>
        </div>

        <div class="meta-bar">
            <div><strong>পরীক্ষা:</strong> {{ $exam->title }}</div>
            <div><strong>শ্রেণি:</strong> {{ $exam->academicClass?->name ?? 'সকল শ্রেণি' }}</div>
            <div><strong>শিক্ষাবর্ষ:</strong> {{ $exam->session_year ?? date('Y') }}</div>
            <div><strong>গ্রেডিং স্কেল:</strong> {{ $report['scale_info']['short_label'] ?? 'NCTB 5.00' }}</div>
            <div><strong>মোট:</strong> {{ $report['kpis']['total_students'] }} | <strong>উত্তীর্ণ:</strong> {{ $report['kpis']['passed_count'] }} ({{ $report['kpis']['pass_rate'] }}%)</div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>ক্রম</th>
                    <th>রোল</th>
                    <th class="left">শিক্ষার্থীর নাম</th>
                    <th>শাখা</th>
                    @foreach($report['subjects'] as $sub)
                    <th>
                        {{ $sub['name'] }}
                        <div style="font-size:9px; font-weight:400;">পূর্ণ: {{ $sub['full_marks'] }}</div>
                    </th>
                    @endforeach
                    <th>মোট</th>
                    <th>%</th>
                    <th>GPA</th>
                    <th>গ্রেড</th>
                    <th>অবস্থা</th>
                </tr>
            </thead>
            <tbody>
                @forelse($report['rows'] as $row)
                <tr>
                    <td><strong>#{{ $row['class_merit_rank'] }}</strong></td>
                    <td>{{ $row['roll_number'] }}</td>
                    <td class="left"><strong>{{ $row['student_name'] }}</strong></td>
                    <td>{{ $row['section_name'] }}</td>
                    @foreach($report['subjects'] as $sub)
                    @php $cell = $row['marks_by_subject'][$sub['name']] ?? null; @endphp
                    <td>
                        @if($cell)
                        <strong>{{ $cell['obtained_marks'] }}</strong> ({{ $cell['grade'] }})
                        @else
                        —
                        @endif
                    </td>
                    @endforeach
                    <td><strong>{{ $row['total_obtained'] }}</strong>/{{ $row['total_possible'] }}</td>
                    <td>{{ $row['percentage'] }}%</td>
                    <td><strong>{{ number_format($row['gpa'], 2) }}</strong></td>
                    <td><span class="{{ $row['grade'] === 'F' ? 'badge-fail' : 'badge-pass' }}">{{ $row['grade'] }}</span></td>
                    <td>{{ $row['status'] === 'passed' ? 'উত্তীর্ণ' : 'অকৃতকার্য' }}</td>
                </tr>
                @empty
                <tr><td colspan="{{ count($report['subjects']) + 9 }}">কোনো ফলাফল পাওয়া যায়নি।</td></tr>
                @endforelse
            </tbody>
        </table>

        <div class="signatures">
            <div class="sig-item"><div class="sig-line"></div><div class="sig-label">শ্রেণি শিক্ষক</div></div>
            <div class="sig-item"><div class="sig-line"></div><div class="sig-label">পরীক্ষা নিয়ন্ত্রক</div></div>
            <div class="sig-item"><div class="sig-line"></div><div class="sig-label">অধ্যক্ষ / প্রধান শিক্ষক</div></div>
        </div>
    </div>

    @elseif($mode === 'merit')
    <div class="sheet">
        <div class="inst-header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="inst-sub">EIIN: {{ $institution->eiin ?? 'N/A' }} &bull; {{ $institution->address ?? $institution->district }}</div>
            <div class="doc-pill">চূড়ান্ত মেধাতালিকা (Merit List)</div>
        </div>

        <div class="meta-bar">
            <div><strong>পরীক্ষা:</strong> {{ $exam->title }}</div>
            <div><strong>শ্রেণি:</strong> {{ $exam->academicClass?->name ?? 'সকল শ্রেণি' }}</div>
            <div><strong>শিক্ষাবর্ষ:</strong> {{ $exam->session_year ?? date('Y') }}</div>
            <div><strong>প্রকাশের তারিখ:</strong> {{ now()->format('d M, Y') }}</div>
        </div>

        <div class="summary-grid">
            <div class="summary-box"><div class="lbl">মোট পরীক্ষার্থী</div><div class="val">{{ $report['kpis']['total_students'] }}</div></div>
            <div class="summary-box"><div class="lbl">উত্তীর্ণ</div><div class="val" style="color:#166534;">{{ $report['kpis']['passed_count'] }} ({{ $report['kpis']['pass_rate'] }}%)</div></div>
            <div class="summary-box"><div class="lbl">অকৃতকার্য</div><div class="val" style="color:#991b1b;">{{ $report['kpis']['failed_count'] }}</div></div>
            <div class="summary-box"><div class="lbl">সর্বোচ্চ গ্রেড ({{ $report['kpis']['top_grade_label'] }})</div><div class="val" style="color:#1d4ed8;">{{ $report['kpis']['top_grade_count'] }}</div></div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>মেধাক্রম</th>
                    <th>শাখা ক্রম</th>
                    <th>রোল</th>
                    <th class="left">শিক্ষার্থীর নাম</th>
                    <th>শাখা</th>
                    <th>মোট নম্বর</th>
                    <th>শতাংশ</th>
                    <th>GPA</th>
                    <th>গ্রেড</th>
                    <th>অবস্থা</th>
                </tr>
            </thead>
            <tbody>
                @forelse($report['rows'] as $row)
                <tr>
                    <td><strong>#{{ $row['class_merit_rank'] }}</strong></td>
                    <td>#{{ $row['section_merit_rank'] }}</td>
                    <td>{{ $row['roll_number'] }}</td>
                    <td class="left"><strong>{{ $row['student_name'] }}</strong></td>
                    <td>{{ $row['section_name'] }}</td>
                    <td><strong>{{ $row['total_obtained'] }}</strong> / {{ $row['total_possible'] }}</td>
                    <td>{{ $row['percentage'] }}%</td>
                    <td><strong>{{ number_format($row['gpa'], 2) }}</strong></td>
                    <td><span class="{{ $row['grade'] === 'F' ? 'badge-fail' : 'badge-pass' }}">{{ $row['grade'] }}</span></td>
                    <td>{{ $row['status'] === 'passed' ? 'উত্তীর্ণ' : 'অকৃতকার্য' }}</td>
                </tr>
                @empty
                <tr><td colspan="10">কোনো ফলাফল পাওয়া যায়নি।</td></tr>
                @endforelse
            </tbody>
        </table>

        <div class="signatures">
            <div class="sig-item"><div class="sig-line"></div><div class="sig-label">শ্রেণি শিক্ষক</div></div>
            <div class="sig-item"><div class="sig-line"></div><div class="sig-label">পরীক্ষা নিয়ন্ত্রক</div></div>
            <div class="sig-item"><div class="sig-line"></div><div class="sig-label">অধ্যক্ষ / প্রধান শিক্ষক</div></div>
        </div>
    </div>

    @else
    {{-- BULK OR INDIVIDUAL MARKSHEETS --}}
    @forelse($report['rows'] as $index => $row)
    <div class="sheet {{ $index + 1 < count($report['rows']) ? 'page-break' : '' }}">
        <div class="inst-header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="inst-sub">EIIN: {{ $institution->eiin ?? 'N/A' }} &bull; {{ $institution->address ?? $institution->district }}</div>
            <div class="doc-pill">একাডেমিক ট্রান্সক্রিপ্ট / মার্কশিট</div>
            <div style="margin-top:6px; font-weight:700; color:#334155;">{{ $exam->title }} ({{ $exam->session_year ?? date('Y') }})</div>
        </div>

        <div class="meta-bar">
            <div>
                <div><strong>শিক্ষার্থীর নাম:</strong> {{ $row['student_name'] }}</div>
                <div><strong>শ্রেণি ও শাখা:</strong> {{ $row['class_name'] }} ({{ $row['section_name'] }})</div>
            </div>
            <div>
                <div><strong>রোল নম্বর:</strong> {{ $row['roll_number'] }}</div>
                <div><strong>ভর্তি আইডি:</strong> {{ $row['admission_number'] ?? 'N/A' }}</div>
            </div>
            <div style="text-align:right;">
                <div><strong>শ্রেণি মেধাক্রম:</strong> #{{ $row['class_merit_rank'] }}</div>
                <div><strong>শাখা মেধাক্রম:</strong> #{{ $row['section_merit_rank'] }}</div>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th style="width:40px;">ক্রম</th>
                    <th class="left">বিষয়ের নাম</th>
                    <th>পূর্ণমান</th>
                    <th>তত্ত্বীয়</th>
                    <th>ব্যবহারিক</th>
                    <th>অভ্যন্তরীণ</th>
                    <th>প্রাপ্ত নম্বর</th>
                    <th>সর্বোচ্চ</th>
                    <th>গ্রেড</th>
                    <th>GP</th>
                </tr>
            </thead>
            <tbody>
                @foreach($row['subject_details'] as $sIdx => $sub)
                <tr>
                    <td>{{ $sIdx + 1 }}</td>
                    <td class="left">
                        <strong>{{ $sub['subject_name'] }}</strong>
                        @if($sub['is_optional'])
                        <span style="font-size:10px; color:#b45309;">(ঐচ্ছিক/৪র্থ)</span>
                        @endif
                    </td>
                    <td>{{ $sub['total_marks'] }}</td>
                    <td>{{ $sub['theory_marks'] ?: '-' }}</td>
                    <td>{{ $sub['practical_marks'] ?: '-' }}</td>
                    <td>{{ $sub['internal_marks'] ?: '-' }}</td>
                    <td><strong>{{ $sub['obtained_marks'] }}</strong></td>
                    <td>{{ $sub['highest_marks'] }}</td>
                    <td><span class="{{ $sub['grade'] === 'F' ? 'badge-fail' : 'badge-pass' }}">{{ $sub['grade'] }}</span></td>
                    <td>{{ number_format($sub['grade_point'], 2) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>

        <div class="summary-grid">
            <div class="summary-box">
                <div class="lbl">মোট প্রাপ্ত নম্বর</div>
                <div class="val">{{ $row['total_obtained'] }} / {{ $row['total_possible'] }}</div>
            </div>
            <div class="summary-box">
                <div class="lbl">শতকরা হার</div>
                <div class="val">{{ $row['percentage'] }}%</div>
            </div>
            <div class="summary-box">
                <div class="lbl">চূড়ান্ত GPA</div>
                <div class="val" style="color:{{ $row['status'] === 'passed' ? '#166534' : '#991b1b' }};">{{ number_format($row['gpa'], 2) }}</div>
            </div>
            <div class="summary-box">
                <div class="lbl">লেটার গ্রেড</div>
                <div class="val" style="color:{{ $row['status'] === 'passed' ? '#166534' : '#991b1b' }};">{{ $row['grade'] }}</div>
            </div>
        </div>

        <div style="border:1px dashed #cbd5e1; border-radius:8px; padding:8px 12px; font-size:11px; color:#475569; margin-bottom:14px;">
            <strong>মূল্যায়ন মন্তব্য:</strong> {{ $row['remarks'] }}
        </div>

        <div class="signatures">
            <div class="sig-item"><div class="sig-line"></div><div class="sig-label">শ্রেণি শিক্ষক</div></div>
            <div class="sig-item"><div class="sig-line"></div><div class="sig-label">পরীক্ষা নিয়ন্ত্রক</div></div>
            <div class="sig-item"><div class="sig-line"></div><div class="sig-label">অধ্যক্ষ / প্রধান শিক্ষক</div></div>
        </div>
    </div>
    @empty
    <div class="sheet" style="text-align:center;">কোনো মার্কশিট পাওয়া যায়নি।</div>
    @endforelse
    @endif
</body>
</html>
