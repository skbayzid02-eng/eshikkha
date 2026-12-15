<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QR কার্ড প্রিন্ট — {{ $institution->name }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Hind Siliguri', Arial, sans-serif; background: #f1f5f9; }
        .page-header {
            background: linear-gradient(135deg, #7c3aed, #4f46e5);
            color: white;
            padding: 16px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .page-header h1 { font-size: 18px; font-weight: 800; }
        .page-header p { font-size: 11px; opacity: 0.8; margin-top: 2px; }
        .print-btn {
            background: white;
            color: #7c3aed;
            border: none;
            padding: 10px 24px;
            border-radius: 12px;
            font-weight: 800;
            font-size: 13px;
            cursor: pointer;
        }
        .cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 16px;
            padding: 24px;
        }
        .card {
            background: white;
            border-radius: 16px;
            padding: 16px;
            border: 1px solid #e2e8f0;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .card-header {
            width: 100%;
            text-align: center;
            border-bottom: 1px solid #f1f5f9;
            padding-bottom: 8px;
        }
        .institution-name {
            font-size: 9px;
            color: #64748b;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .card img.qr {
            width: 120px;
            height: 120px;
            border: 3px solid #f1f5f9;
            border-radius: 10px;
        }
        .student-name {
            font-size: 13px;
            font-weight: 800;
            color: #0f172a;
            text-align: center;
        }
        .student-meta {
            font-size: 10px;
            color: #64748b;
            text-align: center;
            font-family: monospace;
        }
        .roll-badge {
            background: #7c3aed;
            color: white;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 800;
        }
        @media print {
            body { background: white; }
            .page-header { display: none; }
            .cards-grid { padding: 8px; gap: 10px; }
            .card { border: 1px solid #e2e8f0; box-shadow: none; }
        }
    </style>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;600;700&display=swap" rel="stylesheet">
</head>
<body>
    <div class="page-header">
        <div>
            <h1>QR হাজিরা কার্ড — {{ $institution->name }}</h1>
            <p>{{ $className ?? 'সকল শ্রেণি' }} | মোট: {{ count($students) }} জন শিক্ষার্থী</p>
        </div>
        <button class="print-btn" onclick="window.print()">🖨️ প্রিন্ট করুন</button>
    </div>

    <div class="cards-grid">
        @foreach($students as $student)
        <div class="card">
            <div class="card-header">
                <div class="institution-name">{{ $institution->name }}</div>
            </div>
            <!-- QR generated via Google Charts API (no server-side package needed) -->
            <img class="qr"
                 src="https://chart.googleapis.com/chart?cht=qr&chs=200x200&chl={{ urlencode($student->qr_code ?? $student->admission_number) }}&choe=UTF-8"
                 alt="QR Code for {{ $student->name }}"
                 loading="lazy">
            <div class="student-name">{{ $student->name }}</div>
            <div class="student-meta">
                {{ $student->academicClass?->name ?? '' }}
                @if($student->section) • {{ $student->section->name }} @endif
            </div>
            <div class="student-meta">ভর্তি: {{ $student->admission_number }}</div>
            <div class="roll-badge">রোল #{{ $student->roll_number ?? 'N/A' }}</div>
        </div>
        @endforeach
    </div>

    @if(count($students) === 0)
    <div style="text-align:center; padding: 60px; color: #64748b;">
        <div style="font-size: 48px; margin-bottom: 12px;">📋</div>
        <div style="font-size: 16px; font-weight: 700;">এই শ্রেণিতে কোনো শিক্ষার্থী পাওয়া যায়নি।</div>
    </div>
    @endif
</body>
</html>
