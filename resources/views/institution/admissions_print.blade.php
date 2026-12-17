<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        @if($mode === 'receipt')
            ভর্তি ফি রসিদ
        @elseif($mode === 'admit-card')
            ভর্তি পরীক্ষার প্রবেশপত্র
        @elseif($mode === 'merit-list')
            ভর্তি পরীক্ষার মেধা ও অপেক্ষমাণ তালিকা
        @else
            ভর্তি আবেদন রেজিস্টার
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
            max-width: 960px;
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
            max-width: 960px;
            margin: 0 auto 20px auto;
            background: #fff;
            border: 1.5px solid #cbd5e1;
            border-radius: 14px;
            padding: 28px;
            break-inside: avoid;
        }
        .receipt-box { border: 2px dashed #334155; }
        .header {
            text-align: center;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 12px;
            margin-bottom: 18px;
        }
        .inst-name { font-size: 22px; font-weight: 700; color: #064e3b; }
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
        table { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        th, td { border: 1px solid #cbd5e1; padding: 7px 9px; text-align: left; }
        th { background: #0f172a; color: #fff; font-weight: 700; font-size: 11px; }
        tr:nth-child(even) td { background: #f8fafc; }
        .signatures {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 24px;
            margin-top: 42px;
        }
        .sig { text-align: center; }
        .sig-line { border-top: 1px solid #334155; width: 78%; margin: 0 auto 6px auto; }
        .section-title { font-size: 15px; font-weight: 700; margin: 16px 0 8px 0; color: #0f172a; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { border-radius: 0; max-width: 100%; margin-bottom: 14px; padding: 14px; }
            @page { size: A4 portrait; margin: 12mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <strong>ই-শিক্ষা ভর্তি ব্যবস্থাপনা প্রিন্ট</strong>
        <div style="display:flex; gap:8px;">
            <a href="{{ route('institution.admissions') }}" class="btn btn-secondary">ফিরে যান</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">প্রিন্ট / PDF</button>
        </div>
    </div>

    @if($mode === 'receipt' && $application)
        @foreach(['অফিস কপি (Office Copy)', 'শিক্ষার্থী / অভিভাবক কপি (Student Copy)'] as $copyLabel)
        <div class="sheet receipt-box">
            <div class="header">
                <div style="font-size:11px; color:#475569; font-weight:700;">{{ $copyLabel }} &bull; রসিদ নং: {{ $application->receipt_no ?? 'N/A' }}</div>
                <div class="inst-name">{{ $institution->name }}</div>
                <div class="inst-sub">{{ $institution->address ?? '' }} @if($institution->eiin) | EIIN: {{ $institution->eiin }} @endif</div>
                <div class="pill">ভর্তি ফি আদায়ের রসিদ (Admission Fee Receipt)</div>
            </div>

            <table>
                <tr>
                    <th style="width:20%;">আবেদন নং</th>
                    <td style="width:30%;"><strong>{{ $application->application_no }}</strong></td>
                    <th style="width:20%;">তারিখ</th>
                    <td style="width:30%;">{{ $application->paid_at?->format('d M, Y h:i A') ?? now()->format('d M, Y') }}</td>
                </tr>
                <tr>
                    <th>শিক্ষার্থীর নাম</th>
                    <td><strong>{{ $application->applicant_name }}</strong></td>
                    <th>ভর্তির শ্রেণি</th>
                    <td>{{ $application->academicClass?->name ?? '-' }}</td>
                </tr>
                <tr>
                    <th>পিতা / অভিভাবক</th>
                    <td>{{ $application->father_name ?? $application->guardian_name ?? '-' }}</td>
                    <th>মোবাইল নম্বর</th>
                    <td>{{ $application->guardian_phone }}</td>
                </tr>
                <tr>
                    <th>পেমেন্ট মাধ্যম</th>
                    <td>{{ $application->payment_method ?? 'Cash' }}</td>
                    <th>ট্রানজেকশন আইডি</th>
                    <td>{{ $application->transaction_id ?? '-' }}</td>
                </tr>
            </table>

            <table>
                <thead>
                    <tr>
                        <th>বিবরণ</th>
                        <th style="text-align:right; width:25%;">পরিমাণ (টাকা)</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>নির্ধারিত ভর্তি ফি ({{ $application->session?->title ?? 'ভর্তি সেশন' }})</td>
                        <td style="text-align:right;">৳{{ number_format((float)$application->fee_amount, 2) }}</td>
                    </tr>
                    @if((float)$application->discount_amount > 0)
                    <tr>
                        <td>বিশেষ ছাড় / ডিসকাউন্ট</td>
                        <td style="text-align:right;">- ৳{{ number_format((float)$application->discount_amount, 2) }}</td>
                    </tr>
                    @endif
                    <tr>
                        <td><strong>মোট পরিশোধিত (Paid Amount)</strong></td>
                        <td style="text-align:right;"><strong>৳{{ number_format((float)$application->paid_amount, 2) }}</strong></td>
                    </tr>
                    <tr>
                        <td>বকেয়া (Due Amount)</td>
                        <td style="text-align:right;">৳{{ number_format($application->dueFeeAmount(), 2) }}</td>
                    </tr>
                </tbody>
            </table>

            <div class="signatures">
                <div class="sig">
                    <div class="sig-line"></div>
                    <div>অভিভাবকের স্বাক্ষর</div>
                </div>
                <div class="sig">
                    <div class="sig-line"></div>
                    <div>হিসাবরক্ষক ({{ $application->collected_by ?? 'অফিস' }})</div>
                </div>
                <div class="sig">
                    <div class="sig-line"></div>
                    <div>অধ্যক্ষ / প্রধান শিক্ষক</div>
                </div>
            </div>
        </div>
        @endforeach

    @elseif($mode === 'admit-card' && $application)
        <div class="sheet">
            <div class="header">
                <div class="inst-name">{{ $institution->name }}</div>
                <div class="inst-sub">{{ $institution->address ?? '' }} @if($institution->eiin) | EIIN: {{ $institution->eiin }} @endif</div>
                <div class="pill">ভর্তি পরীক্ষার প্রবেশপত্র (Admission Exam Admit Card)</div>
            </div>

            <table>
                <tr>
                    <th style="width:22%;">ভর্তি পরীক্ষার রোল</th>
                    <td style="width:28%; font-size:16px;"><strong>{{ $application->exam_roll ?? 'N/A' }}</strong></td>
                    <th style="width:22%;">আবেদন নম্বর</th>
                    <td style="width:28%;"><strong>{{ $application->application_no }}</strong></td>
                </tr>
                <tr>
                    <th>আবেদনকারীর নাম</th>
                    <td><strong>{{ $application->applicant_name }}</strong></td>
                    <th>ভর্তির শ্রেণি</th>
                    <td>{{ $application->academicClass?->name ?? '-' }}</td>
                </tr>
                <tr>
                    <th>পিতার নাম</th>
                    <td>{{ $application->father_name ?? '-' }}</td>
                    <th>মাতার নাম</th>
                    <td>{{ $application->mother_name ?? '-' }}</td>
                </tr>
                <tr>
                    <th>অভিভাবকের মোবাইল</th>
                    <td>{{ $application->guardian_phone }}</td>
                    <th>পরীক্ষার তারিখ</th>
                    <td>{{ $application->session?->exam_date?->format('d M, Y') ?? 'ঘোষণা সাপেক্ষে' }}</td>
                </tr>
            </table>

            <div style="border:1px solid #cbd5e1; border-radius:8px; padding:12px; background:#f8fafc; margin-top:10px;">
                <strong>পরীক্ষার্থীর জন্য নির্দেশাবলী:</strong>
                <ul style="margin-left:18px; margin-top:6px; line-height:1.7;">
                    <li>পরীক্ষা শুরুর অন্তত ৩০ মিনিট পূর্বে প্রবেশপত্রসহ কেন্দ্রে উপস্থিত থাকতে হবে।</li>
                    <li>প্রবেশপত্র ব্যতীত কোনো পরীক্ষার্থীকে পরীক্ষার হলে প্রবেশ করতে দেওয়া হবে না।</li>
                    <li>পরীক্ষার হলে মোবাইল ফোন বা ইলেকট্রনিক ডিভাইস বহন সম্পূর্ণ নিষিদ্ধ।</li>
                </ul>
            </div>

            <div class="signatures">
                <div class="sig">
                    <div class="sig-line"></div>
                    <div>পরীক্ষার্থীর স্বাক্ষর</div>
                </div>
                <div class="sig">
                    <div class="sig-line"></div>
                    <div>ভর্তি কমিটির আহ্বায়ক</div>
                </div>
                <div class="sig">
                    <div class="sig-line"></div>
                    <div>অধ্যক্ষ / প্রধান শিক্ষক</div>
                </div>
            </div>
        </div>

    @elseif($mode === 'merit-list')
        <div class="sheet">
            <div class="header">
                <div class="inst-name">{{ $institution->name }}</div>
                <div class="inst-sub">{{ $institution->address ?? '' }} @if($activeYear) | শিক্ষাবর্ষ: {{ $activeYear->name }} @endif</div>
                <div class="pill">ভর্তি পরীক্ষার মেধা তালিকা ও অপেক্ষমাণ তালিকা</div>
            </div>

            <div class="section-title">১. মেধা তালিকা (Merit List — মোট উত্তীর্ণ: {{ $applications->count() }} জন)</div>
            <table>
                <thead>
                    <tr>
                        <th>মেধাক্রম</th>
                        <th>পরীক্ষার রোল</th>
                        <th>আবেদন নং</th>
                        <th>শিক্ষার্থীর নাম</th>
                        <th>শ্রেণি</th>
                        <th>লিখিত</th>
                        <th>ভাইভা</th>
                        <th>মোট স্কোর</th>
                        <th>অবস্থা</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($applications as $app)
                    <tr>
                        <td><strong>{{ $app->merit_position ? '#'.$app->merit_position : '-' }}</strong></td>
                        <td>{{ $app->exam_roll ?? '-' }}</td>
                        <td>{{ $app->application_no }}</td>
                        <td><strong>{{ $app->applicant_name }}</strong></td>
                        <td>{{ $app->academicClass?->name ?? '-' }}</td>
                        <td>{{ $app->exam_obtained_marks ?? '-' }}</td>
                        <td>{{ $app->viva_marks ?? 0 }}</td>
                        <td><strong>{{ $app->final_score ?? '-' }}</strong></td>
                        <td>{{ $app->statusLabel() }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="9" style="text-align:center;">কোনো উত্তীর্ণ পরীক্ষার্থী পাওয়া যায়নি।</td></tr>
                    @endforelse
                </tbody>
            </table>

            @if($waitlist->isNotEmpty())
            <div class="section-title">২. অপেক্ষমাণ তালিকা (Waiting List — {{ $waitlist->count() }} জন)</div>
            <table>
                <thead>
                    <tr>
                        <th>অপেক্ষমাণ সিরিয়াল</th>
                        <th>আবেদন নং</th>
                        <th>শিক্ষার্থীর নাম</th>
                        <th>শ্রেণি</th>
                        <th>মোট স্কোর</th>
                        <th>মোবাইল</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($waitlist as $wApp)
                    <tr>
                        <td><strong>#{{ $wApp->waitlist_position ?? '-' }}</strong></td>
                        <td>{{ $wApp->application_no }}</td>
                        <td><strong>{{ $wApp->applicant_name }}</strong></td>
                        <td>{{ $wApp->academicClass?->name ?? '-' }}</td>
                        <td>{{ $wApp->final_score ?? '-' }}</td>
                        <td>{{ $wApp->guardian_phone }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            @endif

            <div class="signatures">
                <div class="sig">
                    <div class="sig-line"></div>
                    <div>পরীক্ষা নিয়ন্ত্রক</div>
                </div>
                <div class="sig">
                    <div class="sig-line"></div>
                    <div>ভর্তি কমিটির আহ্বায়ক</div>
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
                <div class="inst-sub">{{ $institution->address ?? '' }} @if($activeYear) | শিক্ষাবর্ষ: {{ $activeYear->name }} @endif</div>
                <div class="pill">ভর্তি আবেদন ও এনরোলমেন্ট রেজিস্টার</div>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>ক্রমিক</th>
                        <th>আবেদন নং</th>
                        <th>শিক্ষার্থীর নাম</th>
                        <th>শ্রেণি</th>
                        <th>অভিভাবক ও মোবাইল</th>
                        <th>পরীক্ষা</th>
                        <th>পরিশোধিত ফি</th>
                        <th>অবস্থা</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($applications as $i => $app)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $app->application_no }}</td>
                        <td><strong>{{ $app->applicant_name }}</strong></td>
                        <td>{{ $app->academicClass?->name ?? '-' }}</td>
                        <td>{{ $app->guardian_name ?? $app->father_name }} ({{ $app->guardian_phone }})</td>
                        <td>{{ $app->examStatusLabel() }} @if($app->final_score !== null) ({{ $app->final_score }}) @endif</td>
                        <td>৳{{ number_format((float)$app->paid_amount, 0) }}</td>
                        <td>{{ $app->statusLabel() }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="8" style="text-align:center;">কোনো আবেদন পাওয়া যায়নি।</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</body>
</html>
