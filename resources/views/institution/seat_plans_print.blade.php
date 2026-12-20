<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>সিট প্ল্যান প্রিন্ট — {{ $institution->name }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;700;800&display=swap" rel="stylesheet">
    @php
        $shiftLabels = [
            'morning' => 'মর্নিং শিফট',
            'day' => 'ডে শিফট',
            'evening' => 'ইভিনিং শিফট',
        ];
        $singlePlanId = request('plan_id');
    @endphp
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        body {
            font-family: 'Hind Siliguri', 'Plus Jakarta Sans', Arial, sans-serif;
            background: #e2e8f0;
            color: #0f172a;
        }
        .toolbar {
            background: linear-gradient(135deg, #059669, #0f766e);
            color: #fff;
            padding: 14px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            position: sticky;
            top: 0;
            z-index: 20;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.15);
        }
        .toolbar h1 { font-size: 18px; font-weight: 800; }
        .toolbar p { font-size: 12px; opacity: 0.9; margin-top: 2px; }
        .toolbar-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .btn {
            border: none;
            border-radius: 10px;
            padding: 8px 16px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            font-family: inherit;
        }
        .btn-print { background: #fff; color: #059669; }
        .btn-mode { background: rgba(255,255,255,0.18); color: #fff; border: 1px solid rgba(255,255,255,0.3); }
        .btn-mode.active { background: #0f172a; border-color: #0f172a; }

        .page-sheet {
            max-width: 1080px;
            margin: 24px auto;
            background: #fff;
            border-radius: 16px;
            padding: 26px;
            box-shadow: 0 10px 28px rgba(15, 23, 42, 0.08);
            page-break-after: always;
            break-after: page;
        }
        .page-sheet:last-child {
            page-break-after: auto;
            break-after: auto;
        }

        .inst-header {
            text-align: center;
            border-bottom: 2px solid #059669;
            padding-bottom: 12px;
            margin-bottom: 14px;
        }
        .inst-name { font-size: 20px; font-weight: 800; color: #0f172a; }
        .inst-sub { font-size: 11px; color: #475569; margin-top: 2px; }
        .exam-banner {
            display: inline-block;
            margin-top: 8px;
            padding: 4px 14px;
            border-radius: 999px;
            background: #ecfdf5;
            color: #065f46;
            font-size: 13px;
            font-weight: 800;
            border: 1px solid #a7f3d0;
        }

        .meta-bar {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 8px;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 10px 12px;
            margin-bottom: 14px;
            font-size: 11px;
        }
        .meta-item strong { display: block; color: #64748b; font-size: 10px; }
        .meta-item span { font-weight: 800; color: #0f172a; }

        .summary-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
            font-size: 11px;
        }
        .summary-table th, .summary-table td {
            border: 1px solid #cbd5e1;
            padding: 5px 8px;
            text-align: left;
        }
        .summary-table th {
            background: #f1f5f9;
            font-weight: 800;
        }

        .board-box {
            max-width: 340px;
            margin: 0 auto 14px;
            text-align: center;
            background: #1e293b;
            color: #fff;
            padding: 6px 14px;
            border-radius: 8px;
            font-size: 11px;
            font-weight: 700;
        }

        .hall-grid {
            display: grid;
            gap: 10px;
        }
        .bench-card {
            border: 1px solid #94a3b8;
            border-radius: 8px;
            padding: 6px;
            background: #f8fafc;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .bench-head {
            display: flex;
            justify-content: space-between;
            font-size: 9px;
            font-weight: 800;
            color: #475569;
            margin-bottom: 4px;
        }
        .seat-row {
            display: grid;
            gap: 6px;
        }
        .seat-cell {
            background: #fff;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 5px 6px;
            min-height: 52px;
        }
        .seat-cell.empty {
            border-style: dashed;
            color: #94a3b8;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 9px;
        }
        .seat-code {
            font-size: 8.5px;
            font-weight: 800;
            color: #059669;
            font-family: monospace;
        }
        .stu-name {
            font-size: 10px;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.2;
            margin-top: 1px;
        }
        .stu-meta {
            font-size: 9px;
            color: #475569;
            margin-top: 1px;
        }

        .sign-footer {
            margin-top: 28px;
            display: flex;
            justify-content: space-between;
            font-size: 11px;
            color: #334155;
        }
        .sign-line {
            border-top: 1px solid #475569;
            padding-top: 4px;
            width: 180px;
            text-align: center;
            font-weight: 700;
        }

        /* Slips Mode (Photo Seat Cards) */
        .slips-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }
        .desk-slip {
            border: 1.5px dashed #059669;
            border-radius: 12px;
            padding: 12px 14px;
            background: #fff;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .slip-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1.5px solid #e2e8f0;
            padding-bottom: 6px;
            margin-bottom: 10px;
        }
        .slip-seat {
            background: #059669;
            color: #fff;
            padding: 2px 9px;
            border-radius: 6px;
            font-family: monospace;
            font-size: 12px;
            font-weight: 800;
        }
        .slip-room {
            font-size: 10.5px;
            font-weight: 800;
            color: #334155;
        }
        .slip-body {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .slip-photo {
            width: 64px;
            height: 76px;
            border-radius: 8px;
            border: 1.5px solid #cbd5e1;
            overflow: hidden;
            flex-shrink: 0;
            background: #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            font-weight: 800;
            color: #059669;
        }
        .slip-photo img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .slip-info {
            flex: 1;
            min-width: 0;
        }
        .slip-inst {
            font-size: 9.5px;
            color: #64748b;
            font-weight: 700;
        }
        .slip-exam {
            font-size: 10.5px;
            color: #0f766e;
            font-weight: 800;
            margin-bottom: 4px;
        }
        .slip-name {
            font-size: 14px;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.25;
        }
        .slip-details {
            font-size: 11px;
            color: #334155;
            margin-top: 5px;
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            align-items: center;
            justify-content: space-between;
        }
        .slip-roll-badge {
            background: #0f172a;
            color: #fff;
            padding: 2px 9px;
            border-radius: 6px;
            font-size: 11.5px;
            font-weight: 800;
        }

        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .page-sheet {
                margin: 0;
                box-shadow: none;
                border-radius: 0;
                padding: 12px;
                max-width: none;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div>
            <h1>পরীক্ষার সিট প্ল্যান প্রিন্ট — {{ $institution->name }}</h1>
            <p>মোট কক্ষ: {{ $plans->count() }} টি | শিক্ষাবর্ষ: {{ $activeYear?->name ?? date('Y') }}</p>
        </div>
        <div class="toolbar-actions">
            <a href="{{ route('institution.seat-plans.print', array_filter(['plan_id' => $singlePlanId, 'mode' => 'chart'])) }}"
               class="btn btn-mode {{ $mode === 'chart' ? 'active' : '' }}">হল চার্ট</a>
            <a href="{{ route('institution.seat-plans.print', array_filter(['plan_id' => $singlePlanId, 'mode' => 'slips'])) }}"
               class="btn btn-mode {{ $mode === 'slips' ? 'active' : '' }}">ডেস্ক সিট স্লিপ</a>
            <a href="{{ route('institution.seat-plans', array_filter(['plan_id' => $singlePlanId])) }}"
               class="btn btn-mode">ফিরে যান</a>
            <button type="button" class="btn btn-print" onclick="window.print()">🖨️ প্রিন্ট করুন</button>
        </div>
    </div>

    @if(isset($selectedClass) && $selectedClass)
        <div class="page-sheet">
            <div class="inst-header">
                <div class="inst-name">{{ $institution->name }}</div>
                <div class="inst-sub">
                    {{ $institution->district }}, {{ $institution->division }} • EIIN: {{ $institution->eiin ?? 'N/A' }}
                </div>
                <div class="exam-banner">
                    {{ $customExamTitle !== '' ? $customExamTitle : 'পরীক্ষার সিট প্ল্যান' }} — {{ $selectedClass->name }} (মোট {{ $classStudents->count() }} জন শিক্ষার্থী)
                </div>
            </div>

            @if($classStudents->isEmpty())
                <div style="text-align:center; padding: 48px 20px; color: #475569; font-weight: 700;">
                    এই শ্রেণিকক্ষে কোনো শিক্ষার্থী পাওয়া যায়নি।
                </div>
            @else
                <div class="slips-grid">
                    @foreach($classStudents as $idx => $stu)
                    <div class="desk-slip">
                        <div class="slip-top">
                            <span class="slip-seat">সিট #{{ str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT) }}</span>
                            <span class="slip-room">{{ $selectedClass->name }}</span>
                        </div>
                        <div class="slip-body">
                            <div class="slip-photo">
                                @if($stu->user?->avatar)
                                    <img src="{{ asset('storage/' . $stu->user->avatar) }}" alt="{{ $stu->name }}">
                                @else
                                    <span>{{ mb_substr($stu->name, 0, 1) }}</span>
                                @endif
                            </div>
                            <div class="slip-info">
                                <div class="slip-inst">{{ $institution->name }}</div>
                                <div class="slip-exam">{{ $customExamTitle !== '' ? $customExamTitle : 'পরীক্ষার সিট প্ল্যান' }}</div>
                                <div class="slip-name">{{ $stu->name }}</div>
                                <div class="slip-details">
                                    <span>শ্রেণি: <strong>{{ $stu->academicClass?->name ?? $selectedClass->name }}</strong> @if($stu->section) ({{ $stu->section->name }}) @endif</span>
                                    <span class="slip-roll-badge">রোল: {{ $stu->roll_number ?? 'N/A' }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    @endforeach
                </div>
            @endif
        </div>
    @elseif($plans->isEmpty())
        <div style="text-align:center; padding: 64px 20px; color: #475569;">
            <div style="font-size: 18px; font-weight: 800;">প্রিন্ট করার জন্য কোনো সিট প্ল্যান পাওয়া যায়নি।</div>
        </div>
    @else
        @foreach($plans as $plan)
        @php
            $capacity = $plan->rows_count * $plan->columns_count * $plan->seats_per_bench;
            $seatedCount = $plan->allocations->count();
            $allocationsByPos = [];
            $classSummaries = [];
            foreach ($plan->allocations as $alloc) {
                $allocationsByPos["{$alloc->row_no}-{$alloc->col_no}-{$alloc->seat_index}"] = $alloc;
                $secKey = ($alloc->academic_class_id ?? 0).'-'.($alloc->section_id ?? 0);
                if (! isset($classSummaries[$secKey])) {
                    $classSummaries[$secKey] = [
                        'class_name' => $alloc->academicClass?->name ?? 'শ্রেণিহীন',
                        'section_name' => $alloc->section?->name ?? '—',
                        'count' => 0,
                        'rolls' => [],
                    ];
                }
                $classSummaries[$secKey]['count']++;
                if ($alloc->student?->roll_number !== null) {
                    $classSummaries[$secKey]['rolls'][] = (int) $alloc->student->roll_number;
                }
            }
        @endphp
        <div class="page-sheet">
            <div class="inst-header">
                <div class="inst-name">{{ $institution->name }}</div>
                <div class="inst-sub">
                    {{ $institution->district }}, {{ $institution->division }} • EIIN: {{ $institution->eiin ?? 'N/A' }}
                </div>
                <div class="exam-banner">
                    {{ $plan->exam_title }} — {{ $mode === 'slips' ? 'পরীক্ষার্থীর ডেস্ক সিট স্লিপ' : 'হল সিট প্ল্যান চার্ট' }}
                </div>
            </div>

            @if($mode === 'chart')
            <div class="meta-bar">
                <div class="meta-item">
                    <strong>কক্ষ / হল</strong>
                    <span>{{ $plan->room_name }}</span>
                </div>
                <div class="meta-item">
                    <strong>তারিখ ও শিফট</strong>
                    <span>
                        {{ $plan->exam_date ? $plan->exam_date->format('d M, Y') : 'নির্ধারিত নয়' }}
                        ({{ $shiftLabels[$plan->shift] ?? $plan->shift }})
                    </span>
                </div>
                <div class="meta-item">
                    <strong>হল পরিদর্শক</strong>
                    <span>{{ $plan->invigilator?->name ?? 'নির্ধারিত নয়' }}</span>
                </div>
                <div class="meta-item">
                    <strong>আসন সংখ্যা</strong>
                    <span>{{ $seatedCount }} / {{ $capacity }} জন</span>
                </div>
            </div>

            @if(!empty($classSummaries))
            <table class="summary-table">
                <thead>
                    <tr>
                        <th>শ্রেণি</th>
                        <th>শাখা</th>
                        <th>পরীক্ষার্থী সংখ্যা</th>
                        <th>রোল সীমা</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($classSummaries as $sum)
                    @php
                        $rolls = $sum['rolls'];
                        sort($rolls);
                        $range = !empty($rolls) ? (min($rolls) === max($rolls) ? min($rolls) : min($rolls).' – '.max($rolls)) : '—';
                    @endphp
                    <tr>
                        <td><strong>{{ $sum['class_name'] }}</strong></td>
                        <td>{{ $sum['section_name'] }}</td>
                        <td>{{ $sum['count'] }} জন</td>
                        <td>{{ $range }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            @endif

            <div class="board-box">ব্ল্যাকবোর্ড / হল পরিদর্শকের ডেস্ক (সামনের দিক)</div>

            <div class="hall-grid" style="grid-template-columns: repeat({{ $plan->columns_count }}, minmax(0, 1fr));">
                @for($row = 1; $row <= $plan->rows_count; $row++)
                    @for($col = 1; $col <= $plan->columns_count; $col++)
                    @php
                        $benchNo = (($row - 1) * $plan->columns_count) + $col;
                    @endphp
                    <div class="bench-card">
                        <div class="bench-head">
                            <span>বেঞ্চ {{ str_pad((string) $benchNo, 2, '0', STR_PAD_LEFT) }}</span>
                            <span>R{{ $row }}-C{{ $col }}</span>
                        </div>
                        <div class="seat-row" style="grid-template-columns: repeat({{ $plan->seats_per_bench }}, minmax(0, 1fr));">
                            @for($seatIdx = 1; $seatIdx <= $plan->seats_per_bench; $seatIdx++)
                            @php
                                $alloc = $allocationsByPos["{$row}-{$col}-{$seatIdx}"] ?? null;
                            @endphp
                                @if($alloc && $alloc->student)
                                <div class="seat-cell">
                                    <div class="seat-code">{{ $alloc->seat_code }}</div>
                                    <div class="stu-name">{{ $alloc->student->name }}</div>
                                    <div class="stu-meta">
                                        {{ $alloc->academicClass?->name ?? '' }} • রোল {{ $alloc->student->roll_number ?? 'N/A' }}
                                    </div>
                                </div>
                                @else
                                <div class="seat-cell empty">খালি</div>
                                @endif
                            @endfor
                        </div>
                    </div>
                    @endfor
                @endfor
            </div>

            <div class="sign-footer">
                <div class="sign-line">হল পরিদর্শকের স্বাক্ষর</div>
                <div class="sign-line">অধ্যক্ষ / পরীক্ষা নিয়ন্ত্রকের স্বাক্ষর</div>
            </div>
            @else
            <div class="slips-grid">
                @foreach($plan->allocations as $alloc)
                @if($alloc->student)
                <div class="desk-slip">
                    <div class="slip-top">
                        <span class="slip-seat">{{ $alloc->seat_code }}</span>
                        <span class="slip-room">{{ $plan->room_name }}</span>
                    </div>
                    <div class="slip-body">
                        <div class="slip-photo">
                            @if($alloc->student->user?->avatar)
                                <img src="{{ asset('storage/' . $alloc->student->user->avatar) }}" alt="{{ $alloc->student->name }}">
                            @else
                                <span>{{ mb_substr($alloc->student->name, 0, 1) }}</span>
                            @endif
                        </div>
                        <div class="slip-info">
                            <div class="slip-inst">{{ $institution->name }}</div>
                            <div class="slip-exam">{{ $plan->exam_title }}</div>
                            <div class="slip-name">{{ $alloc->student->name }}</div>
                            <div class="slip-details">
                                <span>শ্রেণি: <strong>{{ $alloc->academicClass?->name ?? '' }}</strong> @if($alloc->section) ({{ $alloc->section->name }}) @endif</span>
                                <span class="slip-roll-badge">রোল: {{ $alloc->student->roll_number ?? 'N/A' }}</span>
                            </div>
                        </div>
                    </div>
                </div>
                @endif
                @endforeach
            </div>
            @endif
        </div>
        @endforeach
    @endif
</body>
</html>
