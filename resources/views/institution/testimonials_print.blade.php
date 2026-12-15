<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>প্রশংসাপত্র প্রিন্ট | {{ $institution->name }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Playfair+Display:wght@700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Hind Siliguri', sans-serif;
            background: #e2e8f0;
            color: #0f172a;
            padding: 20px;
        }
        .toolbar {
            max-width: 1060px;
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

        .cert-page {
            max-width: 1060px;
            min-height: 700px;
            margin: 0 auto 24px auto;
            background: #ffffff;
            padding: 18px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.12);
            position: relative;
        }
        .cert-outer {
            border: 6px double #b45309;
            padding: 14px;
            min-height: 660px;
            position: relative;
            background: linear-gradient(180deg, #fffbeb 0%, #ffffff 25%, #ffffff 78%, #fffbeb 100%);
        }
        .cert-outer.theme-royal_emerald {
            border-color: #047857;
            background: linear-gradient(180deg, #ecfdf5 0%, #ffffff 25%, #ffffff 78%, #ecfdf5 100%);
        }
        .cert-outer.theme-modern_navy {
            border-color: #1e3a8a;
            background: linear-gradient(180deg, #eff6ff 0%, #ffffff 25%, #ffffff 78%, #eff6ff 100%);
        }
        .cert-inner {
            border: 2px solid #d97706;
            padding: 28px 42px;
            min-height: 620px;
            position: relative;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .theme-royal_emerald .cert-inner { border-color: #10b981; }
        .theme-modern_navy .cert-inner { border-color: #3b82f6; }

        .watermark {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-24deg);
            font-size: 64px;
            font-weight: 800;
            color: rgba(15, 23, 42, 0.04);
            white-space: nowrap;
            pointer-events: none;
            text-transform: uppercase;
        }
        .meta-top {
            display: flex;
            justify-content: space-between;
            font-size: 13px;
            color: #475569;
            margin-bottom: 8px;
        }
        .inst-header {
            text-align: center;
            margin-bottom: 18px;
        }
        .inst-name {
            font-size: 30px;
            font-weight: 700;
            color: #0f172a;
            letter-spacing: 0.3px;
        }
        .inst-sub {
            font-size: 13px;
            color: #475569;
            margin-top: 2px;
        }
        .cert-badge {
            display: inline-block;
            margin-top: 12px;
            padding: 6px 32px;
            border-radius: 999px;
            background: #b45309;
            color: #ffffff;
            font-size: 20px;
            font-weight: 700;
            letter-spacing: 1px;
        }
        .theme-royal_emerald .cert-badge { background: #047857; }
        .theme-modern_navy .cert-badge { background: #1e3a8a; }
        .cert-badge.en-font { font-family: 'Playfair Display', serif; letter-spacing: 2px; }

        .cert-body {
            font-size: 17px;
            line-height: 2.05;
            text-align: justify;
            color: #1e293b;
            margin: 14px 0 24px 0;
            position: relative;
            z-index: 2;
        }
        .cert-body p { margin-bottom: 14px; }
        .hl {
            font-weight: 700;
            color: #0f172a;
            border-bottom: 1px dotted #64748b;
            padding: 0 3px;
        }
        .footer-grid {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 24px;
            align-items: end;
            margin-top: 32px;
            position: relative;
            z-index: 2;
        }
        .sig-box { text-align: center; }
        .sig-line {
            border-top: 1.5px solid #334155;
            width: 82%;
            margin: 0 auto 6px auto;
        }
        .sig-name { font-size: 14px; font-weight: 700; color: #0f172a; }
        .sig-role { font-size: 13px; color: #475569; font-weight: 600; }
        .verify-box {
            text-align: center;
            border: 1.5px dashed #94a3b8;
            border-radius: 8px;
            padding: 8px 12px;
            font-size: 11px;
            color: #475569;
        }
        .revoked-stamp {
            position: absolute;
            top: 42%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-18deg);
            border: 5px solid #dc2626;
            color: #dc2626;
            font-size: 46px;
            font-weight: 800;
            padding: 8px 28px;
            opacity: 0.7;
            z-index: 10;
        }
        .page-break { page-break-after: always; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .cert-page { box-shadow: none; margin: 0; max-width: 100%; padding: 6px; min-height: auto; }
            @page { size: A4 landscape; margin: 8mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <strong>ই-শিক্ষা প্রশংসাপত্র প্রিন্ট স্টুডিও ({{ $testimonials->count() }} টি)</strong>
        <div style="display:flex; gap:8px;">
            <a href="{{ route('institution.testimonials', ['tab' => 'register']) }}" class="btn btn-secondary">ফিরে যান</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">প্রিন্ট / PDF সংরক্ষণ</button>
        </div>
    </div>

    @forelse($testimonials as $idx => $t)
    @php
        $bnTitles = [
            'testimonial' => 'প্রশংসাপত্র',
            'character' => 'চারিত্রিক সনদপত্র',
            'studentship' => 'অধ্যয়নরত প্রত্যয়নপত্র',
            'transfer' => 'ছাড়পত্র (Transfer Certificate)',
        ];
        $enTitles = [
            'testimonial' => 'TESTIMONIAL',
            'character' => 'CHARACTER CERTIFICATE',
            'studentship' => 'STUDENTSHIP CERTIFICATE',
            'transfer' => 'TRANSFER CERTIFICATE',
        ];
        $isFemale = $t->gender === 'female';
    @endphp
    <div class="cert-page {{ $idx + 1 < $testimonials->count() ? 'page-break' : '' }}">
        <div class="cert-outer theme-{{ $t->template_style }}">
            <div class="cert-inner">
                <div class="watermark">{{ $institution->name }}</div>
                @if($t->status === 'revoked')
                <div class="revoked-stamp">REVOKED / বাতিল</div>
                @endif

                <div>
                    <div class="meta-top">
                        <div>
                            {{ $t->language === 'en' ? 'Serial No:' : 'ক্রমিক নং:' }}
                            <strong>{{ $t->serial_no }}</strong>
                        </div>
                        <div>
                            {{ $t->language === 'en' ? 'Date of Issue:' : 'ইস্যুর তারিখ:' }}
                            <strong>{{ $t->issue_date?->format('d M, Y') }}</strong>
                        </div>
                    </div>

                    <div class="inst-header">
                        <div class="inst-name">{{ $institution->name }}</div>
                        <div class="inst-sub">
                            EIIN: {{ $institution->eiin ?? 'N/A' }}
                            @if($institution->code) &bull; কোড: {{ $institution->code }} @endif
                            @if($institution->address || $institution->district) &bull; {{ $institution->address ?: $institution->district }} @endif
                        </div>
                        <div>
                            <span class="cert-badge {{ $t->language === 'en' ? 'en-font' : '' }}">
                                {{ $t->language === 'en' ? ($enTitles[$t->certificate_type] ?? 'TESTIMONIAL') : ($bnTitles[$t->certificate_type] ?? 'প্রশংসাপত্র') }}
                            </span>
                        </div>
                    </div>

                    @if($t->language === 'en')
                    <div class="cert-body">
                        <p>
                            This is to certify that <span class="hl">{{ $t->student_name }}</span>,
                            {{ $isFemale ? 'daughter' : 'son' }} of
                            <span class="hl">{{ $t->father_name ?: 'N/A' }}</span> and
                            <span class="hl">{{ $t->mother_name ?: 'N/A' }}</span>,
                            @if($t->address) residing at <span class="hl">{{ $t->address }}</span>, @endif
                            is a bonafide student of this institution
                            @if($t->class_name) of class <span class="hl">{{ $t->class_name }}</span>@endif
                            @if($t->group_name) (Group: <span class="hl">{{ $t->group_name }}</span>)@endif
                            @if($t->roll_number), Roll No. <span class="hl">{{ $t->roll_number }}</span>@endif
                            @if($t->registration_no), Registration No. <span class="hl">{{ $t->registration_no }}</span>@endif
                            @if($t->session_year) in session <span class="hl">{{ $t->session_year }}</span>@endif.
                        </p>

                        @if($t->certificate_type === 'testimonial')
                        <p>
                            {{ $isFemale ? 'She' : 'He' }} appeared at the
                            <span class="hl">{{ $t->exam_name ?: 'Final Examination' }}</span>
                            @if($t->passing_year) held in <span class="hl">{{ $t->passing_year }}</span> @endif
                            @if($t->board_name) under <span class="hl">{{ $t->board_name }}</span> @endif
                            and came out successful
                            @if($t->gpa) securing GPA <span class="hl">{{ $t->gpa }}</span>@endif
                            @if($t->grade) (Letter Grade: <span class="hl">{{ $t->grade }}</span>)@endif.
                        </p>
                        @elseif($t->certificate_type === 'transfer')
                        <p>
                            {{ $isFemale ? 'She' : 'He' }} is leaving this institution with all dues cleared up to date.
                            We have no objection to {{ $isFemale ? 'her' : 'his' }} admission into any other educational institution.
                        </p>
                        @endif

                        @if($t->date_of_birth)
                        <p>According to our admission register, {{ $isFemale ? 'her' : 'his' }} date of birth is <span class="hl">{{ $t->date_of_birth->format('d M, Y') }}</span>.</p>
                        @endif

                        <p>
                            {{ $t->conduct_remarks ?: 'To the best of my knowledge, ' . ($isFemale ? 'she' : 'he') . ' bears a good moral character and never took part in any activity subversive of the state or of discipline. I wish ' . ($isFemale ? 'her' : 'him') . ' every success in life.' }}
                        </p>
                    </div>
                    @else
                    <div class="cert-body">
                        <p>
                            এই মর্মে প্রত্যয়ন করা যাচ্ছে যে,
                            <span class="hl">{{ $t->student_name }}</span>,
                            পিতা: <span class="hl">{{ $t->father_name ?: '—' }}</span>,
                            মাতা: <span class="hl">{{ $t->mother_name ?: '—' }}</span>,
                            @if($t->address) ঠিকানা: <span class="hl">{{ $t->address }}</span>, @endif
                            অত্র প্রতিষ্ঠানের একজন {{ $t->certificate_type === 'studentship' ? 'নিয়মিত' : 'সুনামধন্য' }} {{ $isFemale ? 'ছাত্রী' : 'ছাত্র' }}।
                            @if($t->class_name) শ্রেণি: <span class="hl">{{ $t->class_name }}</span>@endif
                            @if($t->section_name) (শাখা: <span class="hl">{{ $t->section_name }}</span>)@endif
                            @if($t->group_name), বিভাগ: <span class="hl">{{ $t->group_name }}</span>@endif
                            @if($t->roll_number), রোল নং: <span class="hl">{{ $t->roll_number }}</span>@endif
                            @if($t->registration_no), রেজিস্ট্রেশন নং: <span class="hl">{{ $t->registration_no }}</span>@endif
                            @if($t->session_year), শিক্ষাবর্ষ: <span class="hl">{{ $t->session_year }}</span>@endif।
                        </p>

                        @if($t->certificate_type === 'testimonial')
                        <p>
                            সে
                            @if($t->passing_year) <span class="hl">{{ $t->passing_year }}</span> সনের @endif
                            <span class="hl">{{ $t->exam_name ?: 'চূড়ান্ত পরীক্ষা' }}</span>-এ
                            @if($t->board_name) <span class="hl">{{ $t->board_name }}</span>-এর অধীনে @endif
                            অংশগ্রহণ করে
                            @if($t->gpa) জিপিএ <span class="hl">{{ $t->gpa }}</span>@endif
                            @if($t->grade) (লেটার গ্রেড: <span class="hl">{{ $t->grade }}</span>)@endif
                            অর্জন করে কৃতিত্বের সাথে উত্তীর্ণ হয়েছে।
                        </p>
                        @elseif($t->certificate_type === 'transfer')
                        <p>
                            প্রতিষ্ঠানের সকল পাওনাদি পরিশোধপূর্বক তাঁকে এই ছাড়পত্র (Transfer Certificate) প্রদান করা হলো। অন্য যেকোনো শিক্ষা প্রতিষ্ঠানে তাঁর ভর্তিতে আমাদের কোনো আপত্তি নেই।
                        </p>
                        @endif

                        @if($t->date_of_birth)
                        <p>প্রতিষ্ঠানের ভর্তি রেজিস্টার অনুযায়ী তাঁর জন্ম তারিখ: <span class="hl">{{ $t->date_of_birth->format('d/m/Y') }}</span>।</p>
                        @endif

                        <p>
                            {{ $t->conduct_remarks ?: 'আমার জানামতে প্রতিষ্ঠানে অধ্যয়নকালীন সময়ে তাঁর স্বভাব-চরিত্র অত্যন্ত ভালো ও প্রশংসনীয় ছিল। সে রাষ্ট্র বা প্রতিষ্ঠানের শৃঙ্খলা পরিপন্থী কোনো কাজে জড়িত ছিল না। আমি তাঁর সর্বাঙ্গীণ উন্নতি ও উজ্জ্বল ভবিষ্যৎ কামনা করি।' }}
                        </p>
                    </div>
                    @endif
                </div>

                <div class="footer-grid">
                    <div class="sig-box">
                        <div class="sig-line"></div>
                        <div class="sig-role">{{ $t->language === 'en' ? 'Prepared & Verified By' : 'প্রস্তুত ও যাচাইকারী' }}</div>
                    </div>

                    <div class="verify-box">
                        <div><strong>{{ $t->language === 'en' ? 'OFFICIAL VERIFICATION' : 'অফিশিয়াল ভেরিফিকেশন' }}</strong></div>
                        <div style="font-family:monospace; font-weight:700; color:#0f172a; margin-top:2px;">{{ $t->verification_code }}</div>
                        <div style="font-size:10px; margin-top:2px;">eShikkha Verified Certificate</div>
                    </div>

                    <div class="sig-box">
                        @if($t->signatory_name)
                        <div class="sig-name">{{ $t->signatory_name }}</div>
                        @endif
                        <div class="sig-line"></div>
                        <div class="sig-role">{{ $t->signatory_designation }}</div>
                        <div style="font-size:11px; color:#64748b;">{{ $institution->name }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @empty
    <div class="cert-page" style="text-align:center; padding:60px;">প্রিন্ট করার জন্য কোনো সক্রিয় প্রশংসাপত্র পাওয়া যায়নি।</div>
    @endforelse
</body>
</html>
