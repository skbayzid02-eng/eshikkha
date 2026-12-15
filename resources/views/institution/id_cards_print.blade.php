<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>আইডি কার্ড প্রিন্ট — {{ $institution->name }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;700;800&display=swap" rel="stylesheet">
    @php
        $themes = [
            'classic_emerald' => ['primary' => '#059669', 'secondary' => '#0f766e', 'soft' => '#ecfdf5', 'text' => '#065f46'],
            'modern_indigo' => ['primary' => '#4f46e5', 'secondary' => '#2563eb', 'soft' => '#eef2ff', 'text' => '#3730a3'],
            'royal_teal' => ['primary' => '#0f766e', 'secondary' => '#0e7490', 'soft' => '#f0fdfa', 'text' => '#115e59'],
            'crimson_gold' => ['primary' => '#be123c', 'secondary' => '#d97706', 'soft' => '#fff1f2', 'text' => '#9f1239'],
        ];
        $palette = $themes[$template] ?? $themes['classic_emerald'];
        $records = $type === 'teacher' ? $teachers : $students;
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
            background: linear-gradient(135deg, {{ $palette['primary'] }}, {{ $palette['secondary'] }});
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

        .toolbar-actions { display: flex; gap: 10px; align-items: center; }

        .btn {
            border: none;
            border-radius: 10px;
            padding: 9px 18px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            font-family: inherit;
        }
        .btn-print { background: #fff; color: {{ $palette['primary'] }}; }
        .btn-back { background: rgba(255,255,255,0.18); color: #fff; border: 1px solid rgba(255,255,255,0.3); }

        .sheet {
            padding: 24px;
            display: flex;
            flex-wrap: wrap;
            gap: 18px;
            justify-content: center;
        }

        .card-pair {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            justify-content: center;
            break-inside: avoid;
            page-break-inside: avoid;
        }

        /* CR80 Portrait: 54mm x 85.6mm scaled cleanly */
        .id-card {
            background: #ffffff;
            border-radius: 12px;
            overflow: hidden;
            border: 1px solid #cbd5e1;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.08);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
        }

        .id-card.portrait {
            width: 215px;
            height: 340px;
        }

        .id-card.landscape {
            width: 340px;
            height: 215px;
        }

        .card-top {
            background: linear-gradient(135deg, {{ $palette['primary'] }}, {{ $palette['secondary'] }});
            color: #fff;
            padding: 10px 12px 12px;
            text-align: center;
        }

        .landscape .card-top {
            padding: 7px 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            text-align: left;
        }

        .inst-title {
            font-size: 11px;
            font-weight: 800;
            line-height: 1.25;
        }
        .inst-sub {
            font-size: 8.5px;
            opacity: 0.9;
            margin-top: 1px;
        }
        .card-role-pill {
            display: inline-block;
            margin-top: 5px;
            padding: 2px 8px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.22);
            font-size: 8px;
            font-weight: 800;
            letter-spacing: 0.5px;
        }
        .landscape .card-role-pill { margin-top: 0; }

        .card-body {
            padding: 10px 12px;
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: space-between;
        }

        .landscape .card-body {
            flex-direction: row;
            align-items: center;
            gap: 10px;
            padding: 8px 12px;
        }

        .avatar-box {
            width: 66px;
            height: 76px;
            border-radius: 10px;
            border: 2px solid {{ $palette['primary'] }};
            background: {{ $palette['soft'] }};
            color: {{ $palette['text'] }};
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            font-weight: 800;
            overflow: hidden;
            flex-shrink: 0;
        }
        .avatar-box img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .portrait .info-wrap {
            width: 100%;
            text-align: center;
            margin-top: 4px;
        }
        .landscape .info-wrap {
            flex: 1;
            min-width: 0;
        }

        .person-name {
            font-size: 12.5px;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.25;
        }
        .person-class {
            display: inline-block;
            margin-top: 3px;
            padding: 2px 8px;
            border-radius: 999px;
            background: {{ $palette['soft'] }};
            color: {{ $palette['text'] }};
            font-size: 9px;
            font-weight: 700;
        }

        .meta-table {
            width: 100%;
            margin-top: 6px;
            font-size: 9px;
            text-align: left;
            border-collapse: collapse;
        }
        .meta-table td {
            padding: 1.5px 0;
            vertical-align: top;
        }
        .meta-label {
            color: #64748b;
            width: 56px;
            font-weight: 600;
        }
        .meta-val {
            color: #0f172a;
            font-weight: 700;
        }

        .card-bottom {
            border-top: 1px solid #e2e8f0;
            padding: 6px 10px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #f8fafc;
        }

        .sign-area {
            text-align: center;
            font-size: 8px;
            color: #475569;
        }
        .sign-line {
            width: 72px;
            border-top: 1px solid #64748b;
            margin: 12px auto 2px;
        }
        .valid-text {
            font-size: 8px;
            color: #64748b;
            margin-top: 1px;
        }

        .qr-holder {
            padding: 2px;
            background: #fff;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
        }

        /* Back side styling */
        .back-body {
            padding: 12px;
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            font-size: 9.5px;
            color: #334155;
        }
        .back-note {
            background: {{ $palette['soft'] }};
            border: 1px dashed {{ $palette['primary'] }};
            border-radius: 8px;
            padding: 7px 8px;
            font-size: 8.5px;
            line-height: 1.4;
            color: #1e293b;
            text-align: center;
        }
        .back-details {
            font-size: 8.8px;
            line-height: 1.5;
        }
        .back-footer {
            background: linear-gradient(135deg, {{ $palette['primary'] }}, {{ $palette['secondary'] }});
            color: #fff;
            text-align: center;
            padding: 6px 8px;
            font-size: 8.5px;
            font-weight: 700;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #64748b;
            font-size: 15px;
            font-weight: 700;
        }

        @media print {
            body { background: #ffffff; }
            .toolbar { display: none; }
            .sheet { padding: 6mm; gap: 6mm; }
            .id-card { box-shadow: none; border: 1px solid #94a3b8; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div>
            <h1>আইডি কার্ড প্রিন্ট শীট — {{ $institution->name }}</h1>
            <p>
                {{ $type === 'teacher' ? 'শিক্ষক ও স্টাফ' : ($className ?? 'সকল শ্রেণির শিক্ষার্থী') }}
                | মোট কার্ড: {{ $records->count() }} টি
                | ধরন: {{ $orientation === 'landscape' ? 'আড়াআড়ি' : 'লম্বালম্বি' }}
            </p>
        </div>
        <div class="toolbar-actions">
            <a href="{{ route('institution.id-cards', ['tab' => $type]) }}" class="btn btn-back">← ফিরে যান</a>
            <button type="button" onclick="window.print()" class="btn btn-print">🖨️ প্রিন্ট করুন</button>
        </div>
    </div>

    @if($records->isEmpty())
    <div class="empty-state">
        প্রিন্ট করার জন্য কোনো {{ $type === 'teacher' ? 'শিক্ষক' : 'শিক্ষার্থী' }} পাওয়া যায়নি।
    </div>
    @else
    <div class="sheet">
        @foreach($records as $record)
        @php
            $isTeacher = $type === 'teacher';
            $qrValue = $isTeacher
                ? ($record->employee_id ?: ('TCH-' . $record->id))
                : ($record->admission_number ?: ('STU-' . $record->id));
            $displayCode = $qrValue;
        @endphp
        <div class="card-pair">
            <!-- FRONT SIDE -->
            <div class="id-card {{ $orientation }}">
                <div class="card-top">
                    <div>
                        <div class="inst-title">{{ $institution->name }}</div>
                        <div class="inst-sub">EIIN: {{ $institution->eiin ?? 'N/A' }} • {{ $institution->district }}</div>
                    </div>
                    <span class="card-role-pill">{{ $isTeacher ? 'FACULTY & STAFF ID' : 'STUDENT ID CARD' }}</span>
                </div>

                <div class="card-body">
                    <div class="avatar-box">
                        @if($record->user?->avatar)
                        <img src="{{ asset('storage/' . $record->user->avatar) }}" alt="{{ $record->name }}">
                        @else
                        <span>{{ mb_substr($record->name, 0, 1) }}</span>
                        @endif
                    </div>

                    <div class="info-wrap">
                        <div class="person-name">{{ $record->name }}</div>
                        @if($isTeacher)
                        <div class="person-class">{{ $record->designation ?? 'শিক্ষক' }}</div>
                        @else
                        <div class="person-class">
                            {{ $record->academicClass?->name ?? 'শ্রেণি নেই' }}
                            @if($record->section) • {{ $record->section->name }} @endif
                        </div>
                        @endif

                        <table class="meta-table">
                            @if($isTeacher)
                            <tr>
                                <td class="meta-label">আইডি নং</td>
                                <td class="meta-val">: {{ $displayCode }}</td>
                            </tr>
                            <tr>
                                <td class="meta-label">বিভাগ</td>
                                <td class="meta-val">: {{ $record->department ?? 'সাধারণ' }}</td>
                            </tr>
                            <tr>
                                <td class="meta-label">মোবাইল</td>
                                <td class="meta-val">: {{ $record->phone ?? 'N/A' }}</td>
                            </tr>
                            <tr>
                                <td class="meta-label">যোগদান</td>
                                <td class="meta-val">: {{ $record->joining_date?->format('d/m/Y') ?? 'N/A' }}</td>
                            </tr>
                            @else
                            <tr>
                                <td class="meta-label">ভর্তি নং</td>
                                <td class="meta-val">: {{ $displayCode }}</td>
                            </tr>
                            <tr>
                                <td class="meta-label">রোল নং</td>
                                <td class="meta-val">: #{{ $record->roll_number ?? 'N/A' }}</td>
                            </tr>
                            <tr>
                                <td class="meta-label">রক্তের গ্রুপ</td>
                                <td class="meta-val" style="color:#be123c;">: {{ $record->blood_group ?? 'N/A' }}</td>
                            </tr>
                            <tr>
                                <td class="meta-label">অভিভাবক</td>
                                <td class="meta-val">: {{ $record->guardian_phone ?? 'N/A' }}</td>
                            </tr>
                            @endif
                        </table>
                    </div>
                </div>

                <div class="card-bottom">
                    <div class="sign-area">
                        <div class="sign-line"></div>
                        <div style="font-weight:700;">{{ $principalLabel }}</div>
                        <div class="valid-text">মেয়াদ: {{ $validUntil }}</div>
                    </div>
                    <div class="qr-holder">
                        <div class="print-qr-box" data-qr="{{ $qrValue }}" data-size="{{ $orientation === 'landscape' ? '40' : '44' }}"></div>
                    </div>
                </div>
            </div>

            <!-- BACK SIDE -->
            @if($showBack)
            <div class="id-card {{ $orientation }}">
                <div class="card-top">
                    <div>
                        <div class="inst-title">{{ $institution->name }}</div>
                        <div class="inst-sub">পরিচয়পত্রের পিছনের অংশ (Back Side)</div>
                    </div>
                    <span class="card-role-pill">{{ $activeYear?->name ?? date('Y') }}</span>
                </div>

                <div class="back-body">
                    <div class="back-note">
                        এই পরিচয়পত্রটি <strong>{{ $institution->name }}</strong>-এর সম্পত্তি। কার্ডটি কোথাও পাওয়া গেলে অনুগ্রহ করে নিচের ঠিকানায় বা ফোনে যোগাযোগ করে ফেরত দিন।
                    </div>

                    <div class="back-details">
                        @if(! $isTeacher)
                        <div><strong>পিতা:</strong> {{ $record->father_name ?? ($record->guardian_name ?? 'N/A') }}</div>
                        <div><strong>জন্ম তারিখ:</strong> {{ $record->dob?->format('d/m/Y') ?? 'N/A' }}</div>
                        <div><strong>ঠিকানা:</strong> {{ $record->address ?: ($record->permanent_address ?: ($institution->address ?? 'N/A')) }}</div>
                        @else
                        <div><strong>যোগ্যতা:</strong> {{ $record->qualification ?? 'N/A' }}</div>
                        <div><strong>ইমেইল:</strong> {{ $record->email ?? 'N/A' }}</div>
                        @endif
                        <div style="margin-top:4px; padding-top:4px; border-top:1px dashed #cbd5e1;">
                            <div><strong>প্রতিষ্ঠান:</strong> {{ $institution->address ?? $institution->district }}</div>
                            <div><strong>হেল্পলাইন:</strong> {{ $institution->phone ?? 'N/A' }}</div>
                        </div>
                    </div>

                    <div style="display:flex; align-items:center; justify-content:space-between; font-size:8px; color:#64748b;">
                        <span>ID: <strong style="font-family:monospace; color:#0f172a;">{{ $displayCode }}</strong></span>
                        <span>ইস্যু: {{ now()->format('d/m/Y') }}</span>
                    </div>
                </div>

                <div class="back-footer">
                    ই-শিক্ষা স্মার্ট ক্যাম্পাস ভেরিফাইড কার্ড • {{ $institution->code }}
                </div>
            </div>
            @endif
        </div>
        @endforeach
    </div>
    @endif

    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            if (typeof QRCode === 'undefined') return;
            document.querySelectorAll('.print-qr-box').forEach((el) => {
                const text = el.dataset.qr || 'ESHIKKHA';
                const size = parseInt(el.dataset.size || '44', 10);
                new QRCode(el, {
                    text: text,
                    width: size,
                    height: size,
                    colorDark: '#0f172a',
                    colorLight: '#ffffff',
                    correctLevel: QRCode.CorrectLevel.M,
                });
            });
        });
    </script>
</body>
</html>
