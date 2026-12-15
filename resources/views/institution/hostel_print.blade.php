<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        @if($mode === 'gate-pass')
            আবাসিক গেট পাস
        @elseif($mode === 'room-chart')
            ভবন ও রুমভিত্তিক সিট চার্ট
        @else
            আবাসিক শিক্ষার্থী রেজিস্টার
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
        }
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
        th, td { border: 1px solid #cbd5e1; padding: 7px 8px; text-align: left; }
        th { background: #0f172a; color: #fff; font-weight: 700; font-size: 11px; }
        tr:nth-child(even) td { background: #f8fafc; }
        .room-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
            margin-bottom: 20px;
        }
        .room-box {
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 12px;
            break-inside: avoid;
        }
        .pass-card {
            border: 2px dashed #334155;
            border-radius: 12px;
            padding: 20px;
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
        <strong>ই-শিক্ষা আবাসিক ব্যবস্থাপনা প্রিন্ট</strong>
        <div style="display:flex; gap:8px;">
            <a href="{{ route('institution.hostel') }}" class="btn btn-secondary">ফিরে যান</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">প্রিন্ট / PDF</button>
        </div>
    </div>

    @if($mode === 'gate-pass' && $gatePass)
    @foreach(['অফিস কপি (Office Copy)', 'শিক্ষার্থী / অভিভাবক কপি (Student Copy)'] as $copyLabel)
    <div class="sheet pass-card">
        <div class="header">
            <div style="font-size:11px; color:#64748b; font-weight:700;">{{ $copyLabel }} &bull; পাস নং: GP-{{ str_pad((string) $gatePass->id, 5, '0', STR_PAD_LEFT) }}</div>
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="pill">আবাসিক গেট পাস / ছুটির ছাড়পত্র</div>
        </div>
        <table>
            <tr>
                <th style="width:22%;">শিক্ষার্থীর নাম</th>
                <td style="width:28%;"><strong>{{ $gatePass->student?->name }}</strong></td>
                <th style="width:22%;">শ্রেণি ও রোল</th>
                <td style="width:28%;">{{ $gatePass->student?->academicClass?->name }} (রোল: {{ $gatePass->student?->roll_number }})</td>
            </tr>
            <tr>
                <th>ভবন ও রুম</th>
                <td>{{ $gatePass->allocation?->building?->name }} — রুম {{ $gatePass->allocation?->room?->room_number }}</td>
                <th>ছুটির কারণ</th>
                <td>{{ $gatePass->reason }}</td>
            </tr>
            <tr>
                <th>বহির্গমনের সময়</th>
                <td>{{ $gatePass->out_at?->format('d M, Y h:i A') }}</td>
                <th>প্রত্যাবর্তনের সময়</th>
                <td>{{ $gatePass->expected_return_at?->format('d M, Y h:i A') }}</td>
            </tr>
            <tr>
                <th>অভিভাবক / সাথী</th>
                <td>{{ $gatePass->escort_name ?: '—' }}</td>
                <th>মোবাইল নম্বর</th>
                <td>{{ $gatePass->escort_phone ?: '—' }}</td>
            </tr>
        </table>
        <div class="signatures">
            <div class="sig"><div class="sig-line"></div><strong>শিক্ষার্থী / অভিভাবকের স্বাক্ষর</strong></div>
            <div class="sig"><div class="sig-line"></div><strong>হোস্টেল সুপার / ওয়ার্ডেন</strong></div>
            <div class="sig"><div class="sig-line"></div><strong>নিরাপত্তা প্রহরী (গেট)</strong></div>
        </div>
    </div>
    @endforeach

    @elseif($mode === 'room-chart')
    <div class="sheet">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="inst-sub">EIIN: {{ $institution->eiin ?? 'N/A' }} &bull; তারিখ: {{ now()->format('d M, Y') }}</div>
            <div class="pill">ভবন ও রুমভিত্তিক আবাসিক সিট চার্ট</div>
        </div>

        @foreach($buildings as $b)
        <h3 style="margin: 14px 0 8px 0; color:#1e3a8a; border-left:4px solid #059669; padding-left:8px;">
            {{ $b->name }} (ওয়ার্ডেন: {{ $b->warden_name ?: 'নির্ধারিত নয়' }})
        </h3>
        <div class="room-grid">
            @foreach($b->rooms as $room)
            <div class="room-box">
                <div style="display:flex; justify-content:space-between; border-bottom:1px solid #e2e8f0; padding-bottom:6px; margin-bottom:6px;">
                    <strong>রুম {{ $room->room_number }} ({{ $room->floor_label ?? '' }})</strong>
                    <span>{{ $room->activeAllocations->count() }}/{{ $room->bed_capacity }} সিট</span>
                </div>
                @forelse($room->activeAllocations as $al)
                <div style="font-size:11px; padding:2px 0;">
                    <strong>{{ $al->bed_number }}:</strong> {{ $al->student?->name }} ({{ $al->student?->academicClass?->name }}, রোল {{ $al->student?->roll_number }})
                </div>
                @empty
                <div style="font-size:11px; color:#94a3b8;">কোনো শিক্ষার্থী বরাদ্দ নেই</div>
                @endforelse
            </div>
            @endforeach
        </div>
        @endforeach
    </div>

    @else
    <div class="sheet">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="inst-sub">EIIN: {{ $institution->eiin ?? 'N/A' }} &bull; প্রিন্টের তারিখ: {{ now()->format('d M, Y') }}</div>
            <div class="pill">আবাসিক শিক্ষার্থী রেজিস্টার ({{ $allocations->count() }} জন)</div>
        </div>

        <table>
            <thead>
                <tr>
                    <th style="width:40px;">ক্রম</th>
                    <th>শিক্ষার্থীর নাম</th>
                    <th>শ্রেণি ও রোল</th>
                    <th>ভবন ও রুম</th>
                    <th>সিট</th>
                    <th>মাসিক ফি</th>
                    <th>জরুরি মোবাইল</th>
                    <th>অবস্থা</th>
                </tr>
            </thead>
            <tbody>
                @forelse($allocations as $i => $al)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td><strong>{{ $al->student?->name }}</strong></td>
                    <td>{{ $al->student?->academicClass?->name }} (রোল: {{ $al->student?->roll_number }})</td>
                    <td>{{ $al->building?->name }} — রুম {{ $al->room?->room_number }}</td>
                    <td>{{ $al->bed_number }}</td>
                    <td>৳ {{ number_format($al->monthly_total, 0) }}</td>
                    <td>{{ $al->guardian_emergency_phone ?: '—' }}</td>
                    <td>{{ $al->status === 'on_leave' ? 'ছুটিতে' : 'অবস্থানরত' }}</td>
                </tr>
                @empty
                <tr><td colspan="8" style="text-align:center;">কোনো আবাসিক শিক্ষার্থী পাওয়া যায়নি।</td></tr>
                @endforelse
            </tbody>
        </table>

        <div class="signatures">
            <div class="sig"><div class="sig-line"></div><strong>হোস্টেল সুপার / ওয়ার্ডেন</strong></div>
            <div class="sig"><div class="sig-line"></div><strong>হিসাবরক্ষক</strong></div>
            <div class="sig"><div class="sig-line"></div><strong>অধ্যক্ষ / প্রধান শিক্ষক</strong></div>
        </div>
    </div>
    @endif
</body>
</html>
