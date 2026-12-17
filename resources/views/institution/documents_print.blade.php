<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ডকুমেন্ট ভল্ট রেজিস্টার | {{ $institution->name }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Hind Siliguri', sans-serif; background: #f1f5f9; color: #0f172a; padding: 20px; font-size: 12px; }
        .toolbar { max-width: 960px; margin: 0 auto 16px auto; background: #fff; border: 1px solid #cbd5e1; border-radius: 12px; padding: 12px 18px; display: flex; align-items: center; justify-content: space-between; }
        .btn { border: none; border-radius: 8px; padding: 8px 16px; font-family: inherit; font-size: 13px; font-weight: 700; cursor: pointer; text-decoration: none; }
        .btn-primary { background: #059669; color: #fff; }
        .btn-secondary { background: #e2e8f0; color: #334155; }
        .sheet { max-width: 960px; margin: 0 auto 20px auto; background: #fff; border: 1.5px solid #cbd5e1; border-radius: 14px; padding: 28px; }
        .header { text-align: center; border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 18px; }
        .inst-name { font-size: 22px; font-weight: 700; color: #064e3b; }
        .pill { display: inline-block; margin-top: 8px; padding: 4px 16px; border-radius: 999px; background: #0f172a; color: #fff; font-weight: 700; font-size: 13px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        th, td { border: 1px solid #cbd5e1; padding: 7px 8px; text-align: left; }
        th { background: #0f172a; color: #fff; font-weight: 700; font-size: 11px; }
        tr:nth-child(even) td { background: #f8fafc; }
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
        <strong>নিরাপদ ডকুমেন্ট ভল্ট রেজিস্টার</strong>
        <div style="display:flex; gap:8px;">
            <a href="{{ route('institution.documents') }}" class="btn btn-secondary">ফিরে যান</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">প্রিন্ট / PDF</button>
        </div>
    </div>

    <div class="sheet">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="pill">শিক্ষার্থী ও শিক্ষকের সংরক্ষিত ডকুমেন্ট রেজিস্টার</div>
        </div>
        <table>
            <thead>
                <tr><th>ক্রমিক</th><th>শিরোনাম ও নম্বর</th><th>ক্যাটাগরি</th><th>মালিক</th><th>ফাইল ও সাইজ</th><th>যাচাই অবস্থা</th></tr>
            </thead>
            <tbody>
                @forelse($documents as $i => $d)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td><strong>{{ $d->title }}</strong> @if($d->document_number) ({{ $d->document_number }}) @endif</td>
                    <td>{{ $d->categoryLabel() }}</td>
                    <td>{{ $d->ownerDisplayName() }}</td>
                    <td>{{ $d->original_name }} ({{ $d->formattedSize() }})</td>
                    <td>{{ $d->is_verified ? 'যাচাইকৃত' : 'অযাচাইকৃত' }}</td>
                </tr>
                @empty
                <tr><td colspan="6" style="text-align:center;">কোনো ডকুমেন্ট পাওয়া যায়নি।</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</body>
</html>
