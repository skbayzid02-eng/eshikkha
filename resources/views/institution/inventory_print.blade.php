<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        @if($mode === 'damaged_lost')
            নষ্ট ও হারানো মালামালের প্রতিবেদন
        @elseif($mode === 'transactions')
            মালামাল ক্রয় ও বিক্রয় বিবরণী
        @else
            স্টক ও সম্পদ রেজিস্টার
        @endif
        | {{ $institution->name }}
    </title>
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
        <strong>ইনভেন্টরি ও স্টোর প্রিন্ট</strong>
        <div style="display:flex; gap:8px;">
            <a href="{{ route('institution.inventory') }}" class="btn btn-secondary">ফিরে যান</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">প্রিন্ট / PDF</button>
        </div>
    </div>

    <div class="sheet">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="pill">
                @if($mode === 'damaged_lost')
                    নষ্ট ও হারিয়ে যাওয়া মালামালের প্রতিবেদন
                @elseif($mode === 'transactions')
                    মালামাল ক্রয় ও বিক্রয় বিবরণী
                @else
                    ইনভেন্টরি স্টক ও সম্পদ রেজিস্টার
                @endif
            </div>
        </div>

        @if($mode === 'stock')
        <table>
            <thead>
                <tr><th>কোড</th><th>মালামালের নাম</th><th>ক্যাটাগরি</th><th>অবস্থান</th><th>স্টক</th><th>নষ্ট</th><th>হারানো</th><th>মোট মূল্য</th></tr>
            </thead>
            <tbody>
                @forelse($items as $it)
                <tr>
                    <td>{{ $it->item_code }}</td>
                    <td><strong>{{ $it->name }}</strong></td>
                    <td>{{ $it->categoryLabel() }}</td>
                    <td>{{ $it->location ?? '-' }}</td>
                    <td><strong>{{ $it->stock_quantity }} {{ $it->unit }}</strong></td>
                    <td>{{ $it->damaged_quantity }}</td>
                    <td>{{ $it->lost_quantity }}</td>
                    <td>৳{{ number_format($it->stockValue(), 0) }}</td>
                </tr>
                @empty
                <tr><td colspan="8" style="text-align:center;">কোনো মালামাল নেই।</td></tr>
                @endforelse
            </tbody>
        </table>
        @else
        <table>
            <thead>
                <tr><th>তারিখ</th><th>রেফারেন্স</th><th>ধরন</th><th>মালামাল</th><th>পরিমাণ</th><th>মোট মূল্য</th><th>বিবরণ</th></tr>
            </thead>
            <tbody>
                @forelse($movements as $m)
                <tr>
                    <td>{{ $m->movement_date?->format('d M Y') }}</td>
                    <td>{{ $m->reference_no }}</td>
                    <td>{{ $m->movementTypeLabel() }}</td>
                    <td><strong>{{ $m->item?->name ?? '-' }}</strong></td>
                    <td>{{ $m->quantity }} {{ $m->item?->unit }}</td>
                    <td>৳{{ number_format((float)$m->total_amount, 0) }}</td>
                    <td>{{ $m->remarks ?? $m->party_name ?? '-' }}</td>
                </tr>
                @empty
                <tr><td colspan="7" style="text-align:center;">কোনো লেনদেন নেই।</td></tr>
                @endforelse
            </tbody>
        </table>
        @endif
    </div>
</body>
</html>
