<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        @if($mode === 'receipt')
            মানি রসিদ (Money Receipt)
        @elseif($mode === 'voucher')
            আয়/ব্যয় ভাউচার
        @else
            আর্থিক বিবরণী ({{ $fromDate }} — {{ $toDate }})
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
            padding: 26px;
        }
        .receipt-copy {
            border: 2px dashed #334155;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 18px;
        }
        .header {
            text-align: center;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }
        .inst-name { font-size: 21px; font-weight: 700; color: #064e3b; }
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
        table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        th, td { border: 1px solid #cbd5e1; padding: 7px 8px; text-align: left; }
        th { background: #0f172a; color: #fff; font-weight: 700; font-size: 11px; }
        td.right, th.right { text-align: right; }
        td.center { text-align: center; }
        tr:nth-child(even) td { background: #f8fafc; }
        .totals-row td { background: #ecfdf5 !important; font-weight: 700; }
        .signatures {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 24px;
            margin-top: 38px;
        }
        .sig { text-align: center; }
        .sig-line { border-top: 1px solid #334155; width: 78%; margin: 0 auto 6px auto; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { border: none; border-radius: 0; padding: 8px; max-width: 100%; }
            @page { size: A4 portrait; margin: 10mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <strong>ই-শিক্ষা ফি ও অ্যাকাউন্টস প্রিন্ট</strong>
        <div style="display:flex; gap:8px;">
            <a href="{{ route('institution.fees-accounts') }}" class="btn btn-secondary">ফিরে যান</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">প্রিন্ট / PDF</button>
        </div>
    </div>

    @if($mode === 'receipt' && $fee)
    @php
        $paid = $fee->status === 'paid' ? (float) $fee->amount : (float) $fee->paid_amount;
        $due = max(0, (float) $fee->amount - $paid);
    @endphp
    @foreach(['অফিস কপি (Office Copy)', 'শিক্ষার্থী / অভিভাবক কপি (Student Copy)'] as $copyLbl)
    <div class="sheet receipt-copy">
        <div class="header">
            <div style="font-size:11px; color:#64748b; font-weight:700;">{{ $copyLbl }} &bull; ইনভয়েস: {{ $fee->invoice_no }}</div>
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="inst-sub">EIIN: {{ $institution->eiin ?? 'N/A' }} &bull; {{ $institution->address ?? $institution->district }}</div>
            <div class="pill">মানি রসিদ (Money Receipt)</div>
        </div>
        <table>
            <tr>
                <th style="width:20%;">শিক্ষার্থীর নাম</th>
                <td style="width:30%;"><strong>{{ $fee->student?->name }}</strong></td>
                <th style="width:20%;">শ্রেণি ও রোল</th>
                <td style="width:30%;">{{ $fee->student?->academicClass?->name }} (রোল: {{ $fee->student?->roll_number }})</td>
            </tr>
            <tr>
                <th>ফির বিবরণ</th>
                <td><strong>{{ $fee->title }}</strong></td>
                <th>পেমেন্ট মাধ্যম</th>
                <td>{{ $fee->payment_method ?? '—' }} {{ $fee->transaction_id ? "({$fee->transaction_id})" : '' }}</td>
            </tr>
            <tr>
                <th>মোট ধার্যকৃত ফি</th>
                <td><strong>৳ {{ number_format((float) $fee->amount, 2) }}</strong></td>
                <th>পরিশোধিত / বকেয়া</th>
                <td><strong style="color:#047857;">৳ {{ number_format($paid, 2) }}</strong> / <span style="color:#b91c1c;">৳ {{ number_format($due, 2) }}</span></td>
            </tr>
        </table>
        <div class="signatures">
            <div class="sig"><div class="sig-line"></div><strong>শিক্ষার্থী / অভিভাবক</strong></div>
            <div class="sig"><div class="sig-line"></div><strong>হিসাবরক্ষক / আদায়কারী</strong></div>
            <div class="sig"><div class="sig-line"></div><strong>অধ্যক্ষ / প্রধান শিক্ষক</strong></div>
        </div>
    </div>
    @endforeach

    @elseif($mode === 'voucher' && $transaction)
    <div class="sheet">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="inst-sub">EIIN: {{ $institution->eiin ?? 'N/A' }} &bull; {{ $institution->address ?? $institution->district }}</div>
            <div class="pill">{{ $transaction->type === 'income' ? 'আয় ভাউচার (CREDIT VOUCHER)' : 'ব্যয় ভাউচার (DEBIT VOUCHER)' }}</div>
        </div>
        <table>
            <tr>
                <th style="width:20%;">ভাউচার নম্বর</th>
                <td style="width:30%; font-family:monospace;"><strong>{{ $transaction->voucher_no }}</strong></td>
                <th style="width:20%;">তারিখ</th>
                <td style="width:30%;">{{ $transaction->transaction_date?->format('d M, Y') }}</td>
            </tr>
            <tr>
                <th>হিসাবের খাত</th>
                <td><strong>{{ $transaction->category_name }}</strong></td>
                <th>মাধ্যম ও রেফারেন্স</th>
                <td>{{ $transaction->payment_method }} {{ $transaction->transaction_ref ? "({$transaction->transaction_ref})" : '' }}</td>
            </tr>
            <tr>
                <th>বিবরণ</th>
                <td colspan="3"><strong>{{ $transaction->title }}</strong></td>
            </tr>
            <tr>
                <th>দাতা / প্রাপক</th>
                <td>{{ $transaction->party_name ?: '—' }}</td>
                <th>টাকার পরিমাণ</th>
                <td style="font-size:16px;"><strong>৳ {{ number_format((float) $transaction->amount, 2) }}</strong></td>
            </tr>
            @if($transaction->notes)
            <tr>
                <th>মন্তব্য</th>
                <td colspan="3">{{ $transaction->notes }}</td>
            </tr>
            @endif
        </table>
        <div class="signatures">
            <div class="sig"><div class="sig-line"></div><strong>প্রস্তুতকারী ({{ $transaction->recorded_by ?: 'হিসাবরক্ষক' }})</strong></div>
            <div class="sig"><div class="sig-line"></div><strong>গ্রহণকারী / প্রাপক</strong></div>
            <div class="sig"><div class="sig-line"></div><strong>অনুমোদনকারী (অধ্যক্ষ)</strong></div>
        </div>
    </div>

    @else
    @php
        $sumIncome = (float) $transactions->where('type', 'income')->sum('amount');
        $sumExpense = (float) $transactions->where('type', 'expense')->sum('amount');
        $sumNet = $sumIncome - $sumExpense;
    @endphp
    <div class="sheet">
        <div class="header">
            <div class="inst-name">{{ $institution->name }}</div>
            <div class="inst-sub">EIIN: {{ $institution->eiin ?? 'N/A' }} &bull; সময়কাল: {{ $fromDate }} থেকে {{ $toDate }}</div>
            <div class="pill">আয়-ব্যয় হিসাব বিবরণী ও ক্যাশবুক</div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>তারিখ</th>
                    <th>ভাউচার</th>
                    <th>খাত ও বিবরণ</th>
                    <th>মাধ্যম</th>
                    <th class="right">আয় (৳)</th>
                    <th class="right">ব্যয় (৳)</th>
                </tr>
            </thead>
            <tbody>
                @forelse($transactions as $tx)
                <tr>
                    <td>{{ $tx->transaction_date?->format('d/m/Y') }}</td>
                    <td style="font-family:monospace;">{{ $tx->voucher_no }}</td>
                    <td><strong>{{ $tx->category_name }}</strong> — {{ $tx->title }}</td>
                    <td>{{ $tx->payment_method }}</td>
                    <td class="right">{{ $tx->type === 'income' ? number_format((float) $tx->amount, 2) : '-' }}</td>
                    <td class="right">{{ $tx->type === 'expense' ? number_format((float) $tx->amount, 2) : '-' }}</td>
                </tr>
                @empty
                <tr><td colspan="6" class="center">এই সময়কালে কোনো লেনদেন পাওয়া যায়নি।</td></tr>
                @endforelse
                <tr class="totals-row">
                    <td colspan="4">সর্বমোট (নিট ব্যালেন্স: ৳ {{ number_format($sumNet, 2) }})</td>
                    <td class="right">৳ {{ number_format($sumIncome, 2) }}</td>
                    <td class="right">৳ {{ number_format($sumExpense, 2) }}</td>
                </tr>
            </tbody>
        </table>

        <div class="signatures">
            <div class="sig"><div class="sig-line"></div><strong>হিসাবরক্ষক</strong></div>
            <div class="sig"><div class="sig-line"></div><strong>অধ্যক্ষ / প্রধান শিক্ষক</strong></div>
            <div class="sig"><div class="sig-line"></div><strong>সভাপতি / অডিটর</strong></div>
        </div>
    </div>
    @endif
</body>
</html>
