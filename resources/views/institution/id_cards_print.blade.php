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
        $cs = $cardSettings ?? $institution->resolvedIdCardSettings($activeYear ?? null);
        $primary = $cs['primary_color'] ?? '#059669';
        $secondary = $cs['secondary_color'] ?? '#0f766e';
        $cardBg = $cs['card_bg_color'] ?? '#ffffff';
        $designStyle = $cs['design_style'] ?? 'classic';
        $photoShape = $cs['photo_shape'] ?? 'rounded';
        $bgPattern = $cs['bg_pattern'] ?? 'none';

        $showLogo = (bool) ($cs['show_logo'] ?? true);
        $showEiin = (bool) ($cs['show_eiin'] ?? true);
        $showBloodGroup = (bool) ($cs['show_blood_group'] ?? true);
        $showPhone = (bool) ($cs['show_phone'] ?? true);
        $showQr = (bool) ($cs['show_qr'] ?? true);
        $showSignature = (bool) ($cs['show_signature'] ?? true);

        $logoUrl = $cs['logo_url'] ?? null;
        $signatureUrl = $cs['signature_url'] ?? null;
        $studentCardTitle = $cs['student_card_title'] ?? 'STUDENT IDENTITY CARD';
        $teacherCardTitle = $cs['teacher_card_title'] ?? 'FACULTY & STAFF ID CARD';
        $customBackNote = $cs['back_note'] ?? null;
        $customFooterText = $cs['footer_text'] ?? null;

        $records = $type === 'teacher' ? $teachers : $students;
        $softBg = $primary . '18';

        $photoRadius = match ($photoShape) {
            'circle' => '9999px',
            'square' => '0px',
            default => '10px',
        };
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
            background: linear-gradient(135deg, {{ $primary }}, {{ $secondary }});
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
        .btn-print { background: #fff; color: {{ $primary }}; }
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

        /* CR80 Portrait & Landscape */
        .id-card {
            background-color: {{ $cardBg }};
            border-radius: 12px;
            overflow: hidden;
            border: 1px solid #cbd5e1;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.08);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
        }

        .id-card.style-badge_gold {
            border: 2px solid {{ $primary }};
            box-shadow: 0 0 0 2px #fff inset, 0 6px 18px rgba(15, 23, 42, 0.08);
        }

        .id-card.pattern-dots {
            background-image: radial-gradient(rgba(15, 23, 42, 0.08) 1px, transparent 1px);
            background-size: 9px 9px;
        }

        .id-card.pattern-grid {
            background-image:
                linear-gradient(rgba(15, 23, 42, 0.045) 1px, transparent 1px),
                linear-gradient(90deg, rgba(15, 23, 42, 0.045) 1px, transparent 1px);
            background-size: 13px 13px;
        }

        .watermark-layer {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0.07;
            pointer-events: none;
            z-index: 0;
        }
        .watermark-layer img {
            width: 110px;
            height: 110px;
            object-fit: contain;
        }

        .id-card.portrait {
            width: 215px;
            height: 340px;
        }

        .id-card.landscape {
            width: 340px;
            height: 215px;
        }

        .ribbon-strip {
            position: absolute;
            top: 0;
            bottom: 0;
            left: 0;
            width: 8px;
            background: linear-gradient(180deg, {{ $primary }}, {{ $secondary }});
            z-index: 2;
        }

        .minimal-bar {
            height: 6px;
            width: 100%;
            background: linear-gradient(135deg, {{ $primary }}, {{ $secondary }});
        }

        .card-top {
            background: linear-gradient(135deg, {{ $primary }}, {{ $secondary }});
            color: #fff;
            padding: 10px 12px 11px;
            text-align: center;
            position: relative;
            z-index: 1;
        }

        .style-wave .card-top {
            border-bottom-left-radius: 50% 18px;
            border-bottom-right-radius: 50% 18px;
            padding-bottom: 18px;
        }

        .style-ribbon .card-top,
        .style-minimal .card-top {
            background: transparent;
            color: #0f172a;
            border-bottom: 1px solid #e2e8f0;
            padding: 8px 12px 7px;
        }

        .style-ribbon .card-top,
        .style-ribbon .card-body,
        .style-ribbon .card-bottom,
        .style-ribbon .back-body {
            padding-left: 16px;
        }

        .landscape .card-top {
            padding: 7px 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            text-align: left;
            border-radius: 0;
        }

        .header-brand {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }
        .landscape .header-brand {
            justify-content: flex-start;
        }
        .inst-logo {
            width: 26px;
            height: 26px;
            border-radius: 6px;
            background: rgba(255,255,255,0.92);
            padding: 2px;
            object-fit: contain;
            flex-shrink: 0;
        }

        .inst-title {
            font-size: 10.5px;
            font-weight: 800;
            line-height: 1.2;
        }
        .inst-sub {
            font-size: 8px;
            opacity: 0.88;
            margin-top: 1px;
        }
        .card-role-pill {
            display: inline-block;
            margin-top: 4px;
            padding: 2px 8px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.22);
            font-size: 7.5px;
            font-weight: 800;
            letter-spacing: 0.4px;
        }
        .style-ribbon .card-role-pill,
        .style-minimal .card-role-pill {
            background: {{ $softBg }};
            color: {{ $primary }};
        }
        .landscape .card-role-pill { margin-top: 0; }

        .card-body {
            padding: 9px 12px;
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: space-between;
            position: relative;
            z-index: 1;
        }

        .style-wave.portrait .card-body {
            padding-top: 0;
        }

        .landscape .card-body {
            flex-direction: row;
            align-items: center;
            gap: 10px;
            padding: 8px 12px;
        }

        .avatar-box {
            width: {{ $photoShape === 'circle' ? '66px' : '64px' }};
            height: {{ $photoShape === 'circle' ? '66px' : '74px' }};
            border-radius: {{ $photoRadius }};
            border: 2px solid {{ $primary }};
            background: {{ $softBg }};
            color: {{ $primary }};
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            font-weight: 800;
            overflow: hidden;
            flex-shrink: 0;
        }

        .style-wave.portrait .avatar-box {
            margin-top: -18px;
            box-shadow: 0 0 0 3px #ffffff;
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
            font-size: 12px;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.2;
        }
        .person-class {
            display: inline-block;
            margin-top: 2px;
            padding: 1.5px 8px;
            border-radius: 999px;
            background: {{ $softBg }};
            color: {{ $primary }};
            font-size: 8.5px;
            font-weight: 700;
        }

        .meta-table {
            width: 100%;
            margin-top: 5px;
            font-size: 8.8px;
            text-align: left;
            border-collapse: collapse;
        }
        .meta-table td {
            padding: 1.2px 0;
            vertical-align: top;
        }
        .meta-label {
            color: #64748b;
            width: 54px;
            font-weight: 600;
        }
        .meta-val {
            color: #0f172a;
            font-weight: 700;
        }

        .card-bottom {
            border-top: 1px solid #e2e8f0;
            padding: 5px 10px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: rgba(248, 250, 252, 0.92);
            position: relative;
            z-index: 1;
        }

        .sign-area {
            text-align: center;
            font-size: 7.8px;
            color: #475569;
        }
        .sign-img {
            max-height: 18px;
            max-width: 72px;
            object-fit: contain;
            margin: 0 auto 1px;
            display: block;
        }
        .sign-line {
            width: 72px;
            border-top: 1px solid #64748b;
            margin: 10px auto 2px;
        }
        .sign-line.has-img {
            margin-top: 1px;
        }
        .valid-text {
            font-size: 7.5px;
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
            font-size: 9.2px;
            color: #334155;
            position: relative;
            z-index: 1;
        }
        .back-note {
            background: {{ $softBg }};
            border: 1px dashed {{ $primary }};
            border-radius: 8px;
            padding: 7px 8px;
            font-size: 8.3px;
            line-height: 1.4;
            color: #1e293b;
            text-align: center;
        }
        .back-details {
            font-size: 8.6px;
            line-height: 1.48;
        }
        .back-footer {
            background: linear-gradient(135deg, {{ $primary }}, {{ $secondary }});
            color: #fff;
            text-align: center;
            padding: 6px 8px;
            font-size: 8.2px;
            font-weight: 700;
            position: relative;
            z-index: 1;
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
            .id-card { box-shadow: none; }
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
            <button type="button" onclick="window.print()" class="btn btn-print">⬇️ ডাউনলোড / PDF প্রিন্ট</button>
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
            $rawCode = $isTeacher
                ? ($record->employee_id ?: ('TCH-' . $record->id))
                : ($record->admission_number ?: ('STU-' . $record->id));
            $qrValue = ($isTeacher ? 'ESHIKKHA:TEACHER:' : 'ESHIKKHA:STUDENT:') . $record->id . ':' . $rawCode;
            $displayCode = $record->id_card_number ?: $rawCode;
            $roleTitle = $isTeacher ? $teacherCardTitle : $studentCardTitle;
            $cardClasses = implode(' ', array_filter([
                'id-card',
                $orientation,
                'style-' . $designStyle,
                $bgPattern === 'dots' ? 'pattern-dots' : null,
                $bgPattern === 'grid' ? 'pattern-grid' : null,
            ]));
        @endphp
        <div class="card-pair">
            <!-- FRONT SIDE -->
            <div class="{{ $cardClasses }}">
                @if($bgPattern === 'watermark' && $logoUrl)
                <div class="watermark-layer"><img src="{{ $logoUrl }}" alt=""></div>
                @endif
                @if($designStyle === 'ribbon')
                <div class="ribbon-strip"></div>
                @endif
                @if($designStyle === 'minimal')
                <div class="minimal-bar"></div>
                @endif

                <div class="card-top">
                    <div class="header-brand">
                        @if($showLogo && $logoUrl)
                        <img src="{{ $logoUrl }}" alt="Logo" class="inst-logo">
                        @endif
                        <div>
                            <div class="inst-title">{{ $institution->name }}</div>
                            @if($institution->district)
                            <div class="inst-sub">{{ $institution->district }}</div>
                            @endif
                        </div>
                    </div>
                    <span class="card-role-pill">{{ $roleTitle }}</span>
                </div>

                <div class="card-body">
                    <div class="avatar-box">
                        @if($record->photo_url)
                        <img src="{{ $record->photo_url }}" alt="{{ $record->name }}">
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
                            @if($record->displayGroupLabel()) • {{ $record->displayGroupLabel() }} @endif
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
                            @if($showPhone)
                            <tr>
                                <td class="meta-label">মোবাইল</td>
                                <td class="meta-val">: {{ $record->phone ?? 'N/A' }}</td>
                            </tr>
                            @endif
                            <tr>
                                <td class="meta-label">যোগদান</td>
                                <td class="meta-val">: {{ $record->joining_date?->format('d/m/Y') ?? 'N/A' }}</td>
                            </tr>
                            @else
                            <tr>
                                <td class="meta-label">ভর্তি নং</td>
                                <td class="meta-val">: {{ $record->admission_number }}</td>
                            </tr>
                            <tr>
                                <td class="meta-label">রোল নং</td>
                                <td class="meta-val">: #{{ $record->roll_number ?? 'N/A' }}</td>
                            </tr>
                            @if($showBloodGroup)
                            <tr>
                                <td class="meta-label">রক্তের গ্রুপ</td>
                                <td class="meta-val" style="color:#be123c;">: {{ $record->blood_group ?? 'N/A' }}</td>
                            </tr>
                            @endif
                            @if($showPhone)
                            <tr>
                                <td class="meta-label">অভিভাবক</td>
                                <td class="meta-val">: {{ $record->guardian_phone ?? 'N/A' }}</td>
                            </tr>
                            @endif
                            @endif
                        </table>
                    </div>
                </div>

                <div class="card-bottom">
                    <div class="sign-area">
                        @if($showSignature && $signatureUrl)
                        <img src="{{ $signatureUrl }}" alt="Signature" class="sign-img">
                        @endif
                        <div class="sign-line {{ ($showSignature && $signatureUrl) ? 'has-img' : '' }}"></div>
                        <div style="font-weight:700;">{{ $principalLabel }}</div>
                        <div class="valid-text">মেয়াদ: {{ $validUntil }}</div>
                    </div>
                    @if($showQr)
                    <div class="qr-holder">
                        <div class="print-qr-box" data-qr="{{ $qrValue }}" data-size="{{ $orientation === 'landscape' ? '40' : '44' }}"></div>
                    </div>
                    @endif
                </div>
            </div>

            <!-- BACK SIDE -->
            @if($showBack)
            <div class="{{ $cardClasses }}">
                @if($designStyle === 'ribbon')
                <div class="ribbon-strip"></div>
                @endif
                @if($designStyle === 'minimal')
                <div class="minimal-bar"></div>
                @endif

                <div class="card-top">
                    <div>
                        <div class="inst-title">{{ $institution->name }}</div>
                        <div class="inst-sub">পরিচয়পত্রের পিছনের অংশ (Back Side)</div>
                    </div>
                    <span class="card-role-pill">{{ $activeYear?->name ?? date('Y') }}</span>
                </div>

                <div class="back-body">
                    <div class="back-note">
                        @if($customBackNote)
                            {{ $customBackNote }}
                        @else
                            এই পরিচয়পত্রটি <strong>{{ $institution->name }}</strong>-এর সম্পত্তি। কার্ডটি কোথাও পাওয়া গেলে অনুগ্রহ করে নিচের ঠিকানায় বা ফোনে যোগাযোগ করে ফেরত দিন।
                        @endif
                    </div>

                    <div class="back-details">
                        @if(! $isTeacher)
                        <div><strong>পিতা:</strong> {{ $record->father_name ?? ($record->guardian_name ?? 'N/A') }}</div>
                        <div><strong>জন্ম তারিখ:</strong> {{ $record->dob?->format('d/m/Y') ?? 'N/A' }}</div>
                        <div><strong>ঠিকানা:</strong> {{ $record->address ?: ($record->permanent_address ?: ($institution->address ?? 'N/A')) }}</div>
                        @if($record->user?->email)
                        <div><strong>অ্যাপ লগইন:</strong> <span style="font-family:monospace;">{{ $record->user->email }}</span></div>
                        @endif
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
                    {{ $customFooterText ?: 'ই-শিক্ষা স্মার্ট ক্যাম্পাস ভেরিফাইড কার্ড' }}
                </div>
            </div>
            @endif
        </div>
        @endforeach
    </div>
    @endif

    <script src="{{ asset('js/eshikkha-qr.js') }}"></script>
    <script>
        (function () {
            const renderPrintQrs = () => {
                if (window.EShikkhaQr) {
                    window.EShikkhaQr.renderAll('.print-qr-box');
                }
                @if(!empty($autoDownload))
                setTimeout(() => {
                    window.print();
                }, 450);
                @endif
            };
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', renderPrintQrs);
            } else {
                renderPrintQrs();
            }
        })();
    </script>
</body>
</html>
