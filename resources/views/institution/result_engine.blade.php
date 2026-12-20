@extends('layouts.institution')

@section('page_title', 'রেজাল্ট ইঞ্জিন (Result Engine)')

@section('content')
@php
    $currentScale = $report['scale'] ?? 'bd_5';
    $currentPassPct = (float) ($report['pass_percentage'] ?? 33.0);
    $currentSetting = $report['setting'] ?? null;
    $isPublished = (bool) ($currentSetting?->is_published ?? false);

    $subjectsPayload = $subjects->map(fn ($s) => [
        'id' => $s->id,
        'name' => $s->name,
        'code' => $s->code,
        'full_marks' => (float) $s->full_marks,
        'pass_marks' => (float) $s->pass_marks,
    ])->values();

    $bulkStudentsPayload = $classStudents->map(fn ($st) => [
        'student_id' => $st->id,
        'roll_number' => $st->roll_number,
        'name' => $st->name,
        'section_name' => $st->section?->name ?? 'সাধারণ',
    ])->values();

    $meritRowsPayload = $report['rows'] ?? [];
@endphp

<div class="space-y-6" x-data="{
    activeTab: @js($activeTab),
    publishModal: false,
    searchQuery: '',

    scale: @js($currentScale),
    passPct: {{ $currentPassPct }},

    subjectsCatalog: @js($subjectsPayload),
    existingMarksBySubject: @js($existingMarksBySubject),
    studentsBase: @js($bulkStudentsPayload),

    bulkSubjectId: '',
    bulkSubjectName: @js($selectedSubjectName),
    bulkTotalMarks: 100,
    bulkRows: [],
    importReport: null,

    init() {
        this.syncBulkSubjectDefaults();
        this.loadBulkRows();
    },

    syncBulkSubjectDefaults() {
        const match = this.subjectsCatalog.find(s => s.name === this.bulkSubjectName);
        if (match) {
            this.bulkSubjectId = String(match.id);
            this.bulkTotalMarks = match.full_marks || 100;
        }
    },

    onSubjectSelectChange() {
        const match = this.subjectsCatalog.find(s => String(s.id) === String(this.bulkSubjectId));
        if (match) {
            this.bulkSubjectName = match.name;
            this.bulkTotalMarks = match.full_marks || 100;
            this.loadBulkRows();
        }
    },

    loadBulkRows() {
        const subMap = this.existingMarksBySubject[this.bulkSubjectName] || {};
        this.bulkRows = this.studentsBase.map(st => {
            const ex = subMap[st.student_id];
            if (ex && ex.total_marks) {
                this.bulkTotalMarks = ex.total_marks;
            }
            return {
                student_id: st.student_id,
                roll_number: st.roll_number,
                name: st.name,
                section_name: st.section_name,
                theory_marks: ex ? (ex.theory_marks > 0 ? ex.theory_marks : '') : '',
                practical_marks: ex ? (ex.practical_marks > 0 ? ex.practical_marks : '') : '',
                internal_marks: ex ? (ex.internal_marks > 0 ? ex.internal_marks : '') : '',
                obtained_marks: ex ? ex.obtained_marks : '',
            };
        });
    },

    recalcRowTotal(row) {
        const hasComp = row.theory_marks !== '' || row.practical_marks !== '' || row.internal_marks !== '';
        if (hasComp) {
            const t = parseFloat(row.theory_marks) || 0;
            const p = parseFloat(row.practical_marks) || 0;
            const i = parseFloat(row.internal_marks) || 0;
            const total = Math.min(parseFloat(this.bulkTotalMarks) || 100, Math.max(0, t + p + i));
            row.obtained_marks = Math.round(total * 100) / 100;
        }
    },

    csvCell(value) {
        const text = String(value ?? '');
        return /[,;\t\n\r\x22]/.test(text) ? '\x22' + text.replace(/\x22/g, '\x22\x22') + '\x22' : text;
    },

    downloadMarksTemplate() {
        const header = ['student_id', 'রোল', 'নাম', 'শাখা', 'তত্ত্বীয় (CQ)', 'ব্যবহারিক', 'অভ্যন্তরীণ/MCQ', 'মোট প্রাপ্ত নম্বর'];
        const lines = [header.map(h => this.csvCell(h)).join(',')];
        this.bulkRows.forEach(row => {
            lines.push([
                row.student_id, row.roll_number, row.name, row.section_name,
                row.theory_marks, row.practical_marks, row.internal_marks, row.obtained_marks,
            ].map(v => this.csvCell(v)).join(','));
        });
        const blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        const safeName = (this.bulkSubjectName || 'marks').replace(/[\\/:*?<>|\x22]/g, '_');
        link.href = URL.createObjectURL(blob);
        link.download = safeName + ' - নম্বর টেমপ্লেট.csv';
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(link.href);
    },

    parseCsv(text) {
        const firstLine = text.split(/\r?\n/)[0] || '';
        const counts = { '\t': firstLine.split('\t').length, ';': firstLine.split(';').length, ',': firstLine.split(',').length };
        const delimiter = Object.keys(counts).reduce((a, b) => counts[b] > counts[a] ? b : a, ',');
        const rows = [];
        let row = [];
        let cell = '';
        let inQuotes = false;
        for (let i = 0; i < text.length; i++) {
            const ch = text[i];
            if (inQuotes) {
                if (ch === '\x22' && text[i + 1] === '\x22') { cell += ch; i++; }
                else if (ch === '\x22') { inQuotes = false; }
                else { cell += ch; }
            } else if (ch === '\x22') {
                inQuotes = true;
            } else if (ch === delimiter) {
                row.push(cell); cell = '';
            } else if (ch === '\n' || ch === '\r') {
                if (ch === '\r' && text[i + 1] === '\n') { i++; }
                row.push(cell); rows.push(row); row = []; cell = '';
            } else {
                cell += ch;
            }
        }
        if (cell !== '' || row.length) { row.push(cell); rows.push(row); }
        return rows;
    },

    normalizeMark(value) {
        const text = String(value ?? '').trim().replace(/[০-৯]/g, d => String('০১২৩৪৫৬৭৮৯'.indexOf(d)));
        if (text === '') { return ''; }
        const num = Number(text);
        return Number.isFinite(num) ? num : null;
    },

    importMarksFile(event) {
        const file = event.target.files[0];
        if (!file) { return; }
        const reader = new FileReader();
        reader.onload = e => {
            this.applyImportedMarks(String(e.target.result || ''), file.name);
            event.target.value = '';
        };
        reader.readAsText(file, 'UTF-8');
    },

    applyImportedMarks(text, fileName) {
        const rows = this.parseCsv(text.replace(/^\uFEFF/, ''));
        const report = { fileName, matched: 0, unmatched: [], invalid: [], error: '' };
        if (rows.length < 2) {
            report.error = 'ফাইলে কোনো শিক্ষার্থীর সারি পাওয়া যায়নি।';
            this.importReport = report;
            return;
        }
        const byId = {};
        const byRoll = {};
        this.bulkRows.forEach(r => {
            byId[String(r.student_id)] = r;
            byRoll[String(r.roll_number)] = r;
        });
        const total = parseFloat(this.bulkTotalMarks) || 100;
        rows.slice(1).forEach((cells, index) => {
            const lineNo = index + 2;
            if (cells.every(c => String(c).trim() === '')) { return; }
            const id = String(this.normalizeMark(cells[0]) ?? '');
            const roll = String(this.normalizeMark(cells[1]) ?? '');
            const target = byId[id] || byRoll[roll];
            if (!target) { report.unmatched.push(lineNo); return; }
            const [theory, practical, internal, obtained] = [4, 5, 6, 7].map(k => this.normalizeMark(cells[k]));
            const values = [theory, practical, internal, obtained];
            if (values.every(v => v === '')) { return; }
            if (values.some(v => v === null || (v !== '' && (v < 0 || v > total)))) { report.invalid.push(lineNo); return; }
            const componentSum = [theory, practical, internal].reduce((sum, v) => sum + (v === '' ? 0 : v), 0);
            if (componentSum > total) { report.invalid.push(lineNo); return; }
            target.theory_marks = theory;
            target.practical_marks = practical;
            target.internal_marks = internal;
            target.obtained_marks = obtained;
            this.recalcRowTotal(target);
            report.matched++;
        });
        this.importReport = report;
    },

    previewGrade(obtained) {
        if (obtained === '' || obtained === null || obtained === undefined) {
            return { grade: '—', gp: '—', passed: null };
        }
        const total = parseFloat(this.bulkTotalMarks) || 100;
        const pct = total > 0 ? (parseFloat(obtained) / total) * 100 : 0;
        if (pct < this.passPct) {
            return { grade: 'F', gp: '0.00', passed: false };
        }
        if (this.scale === 'uni_4') {
            if (pct >= 80) return { grade: 'A+', gp: '4.00', passed: true };
            if (pct >= 75) return { grade: 'A', gp: '3.75', passed: true };
            if (pct >= 70) return { grade: 'A-', gp: '3.50', passed: true };
            if (pct >= 65) return { grade: 'B+', gp: '3.25', passed: true };
            if (pct >= 60) return { grade: 'B', gp: '3.00', passed: true };
            if (pct >= 55) return { grade: 'B-', gp: '2.75', passed: true };
            if (pct >= 50) return { grade: 'C+', gp: '2.50', passed: true };
            if (pct >= 45) return { grade: 'C', gp: '2.25', passed: true };
            return { grade: 'D', gp: '2.00', passed: true };
        }
        if (this.scale === 'percentage') {
            if (pct >= 80) return { grade: 'Star', gp: '5.00', passed: true };
            if (pct >= 60) return { grade: '1st', gp: '4.00', passed: true };
            if (pct >= 45) return { grade: '2nd', gp: '3.00', passed: true };
            return { grade: '3rd', gp: '2.00', passed: true };
        }
        if (pct >= 80) return { grade: 'A+', gp: '5.00', passed: true };
        if (pct >= 70) return { grade: 'A', gp: '4.00', passed: true };
        if (pct >= 60) return { grade: 'A-', gp: '3.50', passed: true };
        if (pct >= 50) return { grade: 'B', gp: '3.00', passed: true };
        if (pct >= 40) return { grade: 'C', gp: '2.00', passed: true };
        return { grade: 'D', gp: '1.00', passed: true };
    },

    matchesSearch(name, roll, section) {
        const q = this.searchQuery.trim().toLowerCase();
        if (!q) return true;
        return String(name || '').toLowerCase().includes(q)
            || String(roll || '').toLowerCase().includes(q)
            || String(section || '').toLowerCase().includes(q);
    }
}">

    <!-- ============================================================== -->
    <!-- TOP HEADER BAR                                                 -->
    <!-- ============================================================== -->
    <div class="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs flex flex-col xl:flex-row xl:items-center justify-between gap-4">
        <div class="flex items-center gap-3.5">
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-emerald-600 to-teal-500 text-white flex items-center justify-center text-xl shadow-md shadow-emerald-500/20 shrink-0">
                <i class="fa-solid fa-calculator"></i>
            </div>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">রেজাল্ট ইঞ্জিন (Result Engine)</h2>
                    @if(isset($activeYear) && $activeYear)
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold font-mono bg-indigo-50 text-indigo-700 border border-indigo-200">
                        {{ $activeYear->name }} শিক্ষাবর্ষ
                    </span>
                    @endif
                    @if($selectedExam)
                        @if($isPublished)
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 flex items-center gap-1">
                            <i class="fa-solid fa-circle-check text-[10px]"></i>
                            <span>প্রকাশিত</span>
                        </span>
                        @else
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200 flex items-center gap-1">
                            <i class="fa-solid fa-pen-ruler text-[10px]"></i>
                            <span>খসড়া (Draft)</span>
                        </span>
                        @endif
                    @endif
                </div>
                <p class="text-xs text-slate-500 mt-0.5">স্বয়ংক্রিয় গ্রেডিং ক্যালকুলেশন (NCTB 5.00 / UGC 4.00 / Division), মেধাক্রম নির্ণয়, ট্যাবুলেশন শিট, বাল্ক নম্বর এন্ট্রি ও কম্বাইন্ড রেজাল্ট ইঞ্জিন</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if($selectedExam)
                <a href="{{ route('institution.result-engine.print', ['exam_id' => $selectedExam->id, 'mode' => 'tabulation', 'section_id' => $sectionId]) }}" target="_blank"
                   class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-slate-800 hover:bg-slate-900 shadow-xs flex items-center gap-1.5 transition">
                    <i class="fa-solid fa-table-cells text-xs"></i>
                    <span>ট্যাবুলেশন প্রিন্ট</span>
                </a>
                <a href="{{ route('institution.result-engine.print', ['exam_id' => $selectedExam->id, 'mode' => 'merit', 'section_id' => $sectionId]) }}" target="_blank"
                   class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow-xs flex items-center gap-1.5 transition">
                    <i class="fa-solid fa-trophy text-xs"></i>
                    <span>মেধাতালিকা প্রিন্ট</span>
                </a>
                <a href="{{ route('institution.result-engine.print', ['exam_id' => $selectedExam->id, 'mode' => 'marksheets', 'section_id' => $sectionId]) }}" target="_blank"
                   class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-purple-600 hover:bg-purple-700 shadow-xs flex items-center gap-1.5 transition">
                    <i class="fa-solid fa-scroll text-xs"></i>
                    <span>বাল্ক মার্কশিট</span>
                </a>
                <a href="{{ route('institution.result-engine.export-csv', ['exam_id' => $selectedExam->id, 'section_id' => $sectionId]) }}"
                   class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-teal-600 hover:bg-teal-700 shadow-xs flex items-center gap-1.5 transition">
                    <i class="fa-solid fa-file-csv text-xs"></i>
                    <span>CSV এক্সপোর্ট</span>
                </a>
                <button type="button" @click="publishModal = true"
                        class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white {{ $isPublished ? 'bg-amber-600 hover:bg-amber-700' : 'bg-emerald-600 hover:bg-emerald-700' }} shadow-xs flex items-center gap-1.5 transition">
                    <i class="fa-solid {{ $isPublished ? 'fa-eye-slash' : 'fa-bullhorn' }} text-xs"></i>
                    <span>{{ $isPublished ? 'আনপাবলিশ করুন' : 'ফলাফল প্রকাশ করুন' }}</span>
                </button>
            @endif
        </div>
    </div>

    @if(session('error'))
    <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold flex items-center gap-2.5">
        <i class="fa-solid fa-triangle-exclamation text-rose-600 text-sm shrink-0"></i>
        <span>{{ session('error') }}</span>
    </div>
    @endif

    @if($errors->any())
    <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
        <div class="font-bold flex items-center gap-2">
            <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
            <span>তথ্য যাচাইয়ে ত্রুটি হয়েছে:</span>
        </div>
        <ul class="list-disc list-inside text-[11px]">
            @foreach($errors->all() as $err)
            <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    @if($exams->isEmpty())
    <!-- Empty State when no exams exist -->
    <div class="bg-white rounded-3xl border border-slate-200 p-10 text-center space-y-4">
        <div class="w-16 h-16 rounded-2xl bg-amber-50 text-amber-600 flex items-center justify-center text-3xl mx-auto border border-amber-200">
            <i class="fa-solid fa-calculator"></i>
        </div>
        <div>
            <h3 class="text-lg font-bold text-slate-900">এই শিক্ষাবর্ষে এখনো কোনো পরীক্ষা যুক্ত করা হয়নি</h3>
            <p class="text-xs text-slate-500 mt-1 max-w-md mx-auto">এই শিক্ষাবর্ষের কোনো পরীক্ষা এখনো সিস্টেমে পাওয়া যায়নি।</p>
        </div>
    </div>
    @else

    <!-- ============================================================== -->
    <!-- EXAM FILTER & ENGINE CONTROL PANEL                             -->
    <!-- ============================================================== -->
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-4">
        <!-- Exam & Section Filter Card -->
        <form method="GET" action="{{ route('institution.result-engine') }}" class="xl:col-span-5 bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-xs space-y-3">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-slate-700 uppercase tracking-wider flex items-center gap-1.5">
                    <i class="fa-solid fa-filter text-emerald-600"></i>
                    <span>পরীক্ষা ও শাখা নির্বাচন</span>
                </span>
                @if($selectedExam?->resultEngineSetting?->last_processed_at)
                <span class="text-[11px] text-slate-400">
                    সর্বশেষ প্রসেস: {{ $selectedExam->resultEngineSetting->last_processed_at->diffForHumans() }}
                </span>
                @endif
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">পরীক্ষা নির্বাচন করুন</label>
                    <select name="exam_id" onchange="this.form.submit()" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
                        @foreach($exams as $ex)
                        <option value="{{ $ex->id }}" {{ $selectedExam?->id === $ex->id ? 'selected' : '' }}>
                            {{ $ex->title }} — {{ $ex->academicClass?->name ?? 'সকল শ্রেণি' }} ({{ $ex->exam_results_count }} নম্বর)
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">শাখা ফিল্টার</label>
                    <select name="section_id" onchange="this.form.submit()" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 focus:ring-2 focus:ring-emerald-500">
                        <option value="">সকল শাখা</option>
                        @foreach($examSections as $sec)
                        <option value="{{ $sec->id }}" {{ (int) $sectionId === (int) $sec->id ? 'selected' : '' }}>
                            শাখা: {{ $sec->name }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">ফলাফলের অবস্থা</label>
                    <select name="status" onchange="this.form.submit()" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 focus:ring-2 focus:ring-emerald-500">
                        <option value="">সকল শিক্ষার্থী</option>
                        <option value="passed" {{ $statusFilter === 'passed' ? 'selected' : '' }}>শুধুমাত্র উত্তীর্ণ</option>
                        <option value="failed" {{ $statusFilter === 'failed' ? 'selected' : '' }}>শুধুমাত্র অকৃতকার্য</option>
                    </select>
                </div>
            </div>
        </form>

        <!-- Result Engine Grading & Recalculation Form -->
        @if($selectedExam)
        <form method="POST" action="{{ route('institution.result-engine.process') }}" class="xl:col-span-7 bg-gradient-to-br from-slate-900 to-slate-800 text-white p-4 sm:p-5 rounded-2xl shadow-sm space-y-3">
            @csrf
            <input type="hidden" name="exam_id" value="{{ $selectedExam->id }}">

            <div class="flex items-center justify-between flex-wrap gap-2">
                <div class="flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                    <span class="text-xs font-bold tracking-wide text-emerald-300">গ্রেডিং ইঞ্জিন কনফিগারেশন ও অটো-মেধাক্রম</span>
                </div>
                <span class="text-[11px] text-slate-300">
                    সক্রিয় স্কেল: <strong class="text-white">{{ $report['scale_info']['short_label'] ?? 'NCTB 5.00' }}</strong>
                </span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                <div class="sm:col-span-5">
                    <label class="block text-[11px] font-semibold text-slate-300 mb-1">গ্রেডিং স্কেল</label>
                    <select name="grading_scale" x-model="scale" @change="passPct = (scale === 'uni_4' ? 40 : 33)" class="w-full rounded-xl bg-slate-800 border border-slate-600 px-3 py-2 text-xs font-semibold text-white focus:ring-2 focus:ring-emerald-400">
                        @foreach($scales as $scaleKey => $scaleMeta)
                        <option value="{{ $scaleKey }}" {{ $currentScale === $scaleKey ? 'selected' : '' }}>
                            {{ $scaleMeta['label'] }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-semibold text-slate-300 mb-1">পাস মার্ক (%)</label>
                    <input type="number" step="0.5" min="1" max="90" name="pass_percentage" x-model="passPct"
                           class="w-full rounded-xl bg-slate-800 border border-slate-600 px-3 py-2 text-xs font-bold text-white focus:ring-2 focus:ring-emerald-400">
                </div>

                <div class="sm:col-span-3">
                    <label class="block text-[11px] font-semibold text-slate-300 mb-1">ঐচ্ছিক / ৪র্থ বিষয় (বোনাস)</label>
                    <select name="optional_subject_name" class="w-full rounded-xl bg-slate-800 border border-slate-600 px-3 py-2 text-xs font-medium text-white focus:ring-2 focus:ring-emerald-400">
                        <option value="">কোনোটি নয়</option>
                        @foreach(($report['subjects'] ?? []) as $sub)
                        <option value="{{ $sub['name'] }}" {{ ($currentSetting?->optional_subject_name === $sub['name']) ? 'selected' : '' }}>
                            {{ $sub['name'] }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <button type="submit" class="w-full px-3 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-black text-xs shadow-sm transition flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-bolt"></i>
                        <span>ইঞ্জিন রান</span>
                    </button>
                </div>
            </div>
        </form>
        @endif
    </div>

    @if($selectedExam && $report)
    <!-- ============================================================== -->
    <!-- 5 KPI SUMMARY CARDS                                            -->
    <!-- ============================================================== -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3 sm:gap-4">
        <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-500">মোট পরীক্ষার্থী</span>
                <span class="w-8 h-8 rounded-xl bg-slate-100 text-slate-600 flex items-center justify-center text-xs"><i class="fa-solid fa-users"></i></span>
            </div>
            <div class="text-2xl font-black text-slate-900 mt-2">{{ $report['kpis']['total_students'] }}</div>
            <div class="text-[11px] text-slate-400 mt-0.5">{{ count($report['subjects']) }} টি বিষয়ে মূল্যায়ন</div>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-emerald-200 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-emerald-700">উত্তীর্ণ ও পাসের হার</span>
                <span class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-xs"><i class="fa-solid fa-circle-check"></i></span>
            </div>
            <div class="flex items-baseline gap-2 mt-2">
                <span class="text-2xl font-black text-emerald-700">{{ $report['kpis']['passed_count'] }}</span>
                <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800">{{ $report['kpis']['pass_rate'] }}%</span>
            </div>
            <div class="text-[11px] text-slate-400 mt-0.5">পাস মার্ক ন্যূনতম {{ $currentPassPct }}%</div>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-rose-200 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-rose-700">অকৃতকার্য (F)</span>
                <span class="w-8 h-8 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center text-xs"><i class="fa-solid fa-circle-xmark"></i></span>
            </div>
            <div class="text-2xl font-black text-rose-700 mt-2">{{ $report['kpis']['failed_count'] }}</div>
            <div class="text-[11px] text-slate-400 mt-0.5">১ বা একাধিক বিষয়ে অকৃতকার্য</div>
        </div>

        <div class="bg-white p-4 rounded-2xl border border-indigo-200 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-indigo-700">সর্বোচ্চ গ্রেড ({{ $report['kpis']['top_grade_label'] }})</span>
                <span class="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-xs"><i class="fa-solid fa-star"></i></span>
            </div>
            <div class="text-2xl font-black text-indigo-700 mt-2">{{ $report['kpis']['top_grade_count'] }}</div>
            <div class="text-[11px] text-slate-400 mt-0.5">গড় GPA: {{ number_format($report['kpis']['avg_gpa'], 2) }}</div>
        </div>

        <div class="bg-gradient-to-br from-amber-50 to-orange-50 p-4 rounded-2xl border border-amber-200 shadow-xs col-span-2 lg:col-span-1">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-amber-800">প্রথম স্থান (Topper)</span>
                <span class="w-8 h-8 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center text-xs"><i class="fa-solid fa-crown"></i></span>
            </div>
            <div class="text-sm font-black text-slate-900 mt-2 truncate" title="{{ $report['kpis']['topper_name'] }}">
                {{ $report['kpis']['topper_name'] }}
            </div>
            <div class="text-[11px] text-amber-800 font-semibold mt-0.5">
                রোল {{ $report['kpis']['topper_roll'] }} • {{ $report['kpis']['highest_total'] }}/{{ $report['kpis']['highest_possible'] }}
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB BAR                                                        -->
    <!-- ============================================================== -->
    <div class="bg-white p-1.5 rounded-2xl border border-slate-200 shadow-xs flex flex-wrap gap-1.5">
        <button type="button" @click="activeTab = 'merit'"
                :class="activeTab === 'merit' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 transition">
            <i class="fa-solid fa-ranking-star"></i>
            <span>মেধাতালিকা (Merit List)</span>
        </button>

        <button type="button" @click="activeTab = 'tabulation'"
                :class="activeTab === 'tabulation' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 transition">
            <i class="fa-solid fa-table-cells"></i>
            <span>ট্যাবুলেশন শিট (Tabulation)</span>
        </button>

        <button type="button" @click="activeTab = 'bulk'"
                :class="activeTab === 'bulk' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 transition">
            <i class="fa-solid fa-table-list"></i>
            <span>দ্রুত নম্বর এন্ট্রি (Bulk Entry)</span>
        </button>

        <button type="button" @click="activeTab = 'analytics'"
                :class="activeTab === 'analytics' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 transition">
            <i class="fa-solid fa-chart-pie"></i>
            <span>বিশ্লেষণ ও পরিসংখ্যান</span>
        </button>

        <button type="button" @click="activeTab = 'combined'"
                :class="activeTab === 'combined' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 transition">
            <i class="fa-solid fa-layer-group"></i>
            <span>কম্বাইন্ড রেজাল্ট ইঞ্জিন</span>
        </button>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 1: MERIT LIST & TOP 3 PODIUM                               -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'merit'" class="space-y-5">
        @if(!empty($report['top_three']))
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            @foreach($report['top_three'] as $idx => $topper)
            @php
                $medalColors = [
                    0 => ['bg' => 'from-amber-50 via-yellow-50 to-white border-amber-300', 'badge' => 'bg-amber-500 text-white', 'label' => '১ম স্থান'],
                    1 => ['bg' => 'from-slate-50 via-slate-100/60 to-white border-slate-300', 'badge' => 'bg-slate-600 text-white', 'label' => '২য় স্থান'],
                    2 => ['bg' => 'from-orange-50 via-amber-50/50 to-white border-orange-300', 'badge' => 'bg-orange-600 text-white', 'label' => '৩য় স্থান'],
                ][$idx];
            @endphp
            <div class="bg-gradient-to-br {{ $medalColors['bg'] }} border rounded-2xl p-4 shadow-xs flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $medalColors['badge'] }}">
                        <i class="fa-solid fa-medal"></i> {{ $medalColors['label'] }}
                    </span>
                    <div class="font-black text-slate-900 text-base mt-2 truncate">{{ $topper['student_name'] }}</div>
                    <div class="text-xs text-slate-500">রোল: {{ $topper['roll_number'] }} • শাখা: {{ $topper['section_name'] }}</div>
                </div>
                <div class="text-right shrink-0">
                    <div class="text-xl font-black text-emerald-700">{{ number_format($topper['gpa'], 2) }}</div>
                    <div class="text-[11px] font-bold text-slate-600">গ্রেড: {{ $topper['grade'] }}</div>
                    <div class="text-[11px] text-slate-500">{{ $topper['total_obtained'] }} / {{ $topper['total_possible'] }} ({{ $topper['percentage'] }}%)</div>
                </div>
            </div>
            @endforeach
        </div>
        @endif

        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="p-4 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">চূড়ান্ত মেধাতালিকা — {{ $selectedExam->title }}</h3>
                    <p class="text-[11px] text-slate-500">উত্তীর্ণ প্রথমে → GPA → মোট নম্বর → রোল নম্বর অনুযায়ী স্বয়ংক্রিয় ক্রমবিন্যাস</p>
                </div>
                <div class="relative w-full sm:w-64">
                    <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3 top-1/2 -translate-y-1/2"></i>
                    <input type="text" x-model="searchQuery" placeholder="শিক্ষার্থীর নাম, রোল বা শাখা..."
                           class="w-full pl-8 pr-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500">
                </div>
            </div>

            @if(empty($report['rows']))
            <div class="p-10 text-center text-slate-500 text-xs space-y-2">
                <i class="fa-solid fa-inbox text-3xl text-slate-300"></i>
                <p class="font-semibold">এই পরীক্ষায় এখনো কোনো নম্বর এন্ট্রি পাওয়া যায়নি।</p>
                <button type="button" @click="activeTab = 'bulk'" class="px-4 py-2 rounded-xl bg-emerald-600 text-white font-bold text-xs hover:bg-emerald-700 transition">
                    + দ্রুত নম্বর এন্ট্রি শুরু করুন
                </button>
            </div>
            @else
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3 text-center">মেধাক্রম</th>
                            <th class="px-4 py-3 text-center">শাখা ক্রম</th>
                            <th class="px-4 py-3">রোল</th>
                            <th class="px-4 py-3">শিক্ষার্থীর নাম ও শাখা</th>
                            <th class="px-4 py-3 text-center">বিষয়</th>
                            <th class="px-4 py-3 text-right">মোট নম্বর</th>
                            <th class="px-4 py-3 text-center">শতাংশ</th>
                            <th class="px-4 py-3 text-center">GPA</th>
                            <th class="px-4 py-3 text-center">গ্রেড</th>
                            <th class="px-4 py-3 text-center">অবস্থা</th>
                            <th class="px-4 py-3 text-right">মার্কশিট</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($report['rows'] as $row)
                        <tr x-show="matchesSearch(@js($row['student_name']), @js($row['roll_number']), @js($row['section_name']))"
                            class="hover:bg-slate-50/80 transition">
                            <td class="px-4 py-3 text-center font-black">
                                <span class="inline-flex items-center justify-center w-7 h-7 rounded-full text-xs {{ $row['class_merit_rank'] <= 3 && $row['status'] === 'passed' ? 'bg-amber-100 text-amber-800 border border-amber-300' : 'bg-slate-100 text-slate-700' }}">
                                    #{{ $row['class_merit_rank'] }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-center font-semibold text-slate-600">#{{ $row['section_merit_rank'] }}</td>
                            <td class="px-4 py-3 font-mono font-bold text-slate-800">{{ $row['roll_number'] }}</td>
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900">{{ $row['student_name'] }}</div>
                                <div class="text-[11px] text-slate-400">শাখা: {{ $row['section_name'] }}</div>
                            </td>
                            <td class="px-4 py-3 text-center text-slate-600 font-semibold">{{ $row['subjects_count'] }}</td>
                            <td class="px-4 py-3 text-right font-bold text-slate-900">
                                {{ $row['total_obtained'] }} <span class="text-slate-400 font-normal">/ {{ $row['total_possible'] }}</span>
                            </td>
                            <td class="px-4 py-3 text-center font-semibold text-slate-700">{{ $row['percentage'] }}%</td>
                            <td class="px-4 py-3 text-center font-black {{ $row['status'] === 'passed' ? 'text-emerald-700' : 'text-rose-600' }}">
                                {{ number_format($row['gpa'], 2) }}
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span class="px-2.5 py-1 rounded-lg font-bold text-[11px] {{ $row['grade'] === 'F' ? 'bg-rose-100 text-rose-700' : ($row['grade'] === 'A+' || $row['grade'] === 'Star' ? 'bg-emerald-100 text-emerald-800' : 'bg-indigo-50 text-indigo-700') }}">
                                    {{ $row['grade'] }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-center">
                                @if($row['status'] === 'passed')
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">উত্তীর্ণ</span>
                                @else
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200" title="অকৃতকার্য: {{ implode(', ', $row['failed_subjects']) }}">
                                    অকৃতকার্য ({{ $row['failed_count'] }})
                                </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('institution.result-engine.print', ['exam_id' => $selectedExam->id, 'mode' => 'marksheets', 'student_id' => $row['student_id']]) }}" target="_blank"
                                   class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-emerald-600 hover:text-white text-slate-700 font-bold text-[11px] transition">
                                    <i class="fa-solid fa-print text-[10px]"></i>
                                    <span>মার্কশিট</span>
                                </a>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 2: FULL TABULATION SHEET                                   -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'tabulation'" style="display: none;" class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-bold text-slate-900">পূর্ণাঙ্গ ট্যাবুলেশন শিট (Tabulation Sheet)</h3>
                <p class="text-[11px] text-slate-500">প্রতিটি শিক্ষার্থীর বিষয়ভিত্তিক প্রাপ্ত নম্বর, গ্রেড, সর্বোচ্চ নম্বর, মোট নম্বর ও মেধাক্রম</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('institution.result-engine.export-csv', ['exam_id' => $selectedExam->id, 'section_id' => $sectionId]) }}"
                   class="px-3 py-1.5 rounded-lg bg-teal-50 text-teal-700 border border-teal-200 hover:bg-teal-100 text-xs font-bold flex items-center gap-1.5 transition">
                    <i class="fa-solid fa-file-csv"></i> CSV ডাউনলোড
                </a>
                <a href="{{ route('institution.result-engine.print', ['exam_id' => $selectedExam->id, 'mode' => 'tabulation', 'section_id' => $sectionId]) }}" target="_blank"
                   class="px-3 py-1.5 rounded-lg bg-slate-800 text-white hover:bg-slate-900 text-xs font-bold flex items-center gap-1.5 transition">
                    <i class="fa-solid fa-print"></i> প্রিন্ট (A4 Landscape)
                </a>
            </div>
        </div>

        @if(empty($report['rows']) || empty($report['subjects']))
        <div class="p-10 text-center text-xs text-slate-500">ট্যাবুলেশন শিট তৈরির জন্য এখনো পর্যাপ্ত নম্বর এন্ট্রি নেই।</div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-xs border-collapse">
                <thead class="bg-slate-900 text-white">
                    <tr>
                        <th class="px-3 py-3 border border-slate-700 text-center sticky left-0 bg-slate-900 z-10">ক্রম</th>
                        <th class="px-3 py-3 border border-slate-700 text-center">রোল</th>
                        <th class="px-3 py-3 border border-slate-700 text-left min-w-[160px]">শিক্ষার্থীর নাম</th>
                        @foreach($report['subjects'] as $sub)
                        <th class="px-3 py-2.5 border border-slate-700 text-center min-w-[105px]">
                            <div class="font-bold leading-tight">
                                {{ $sub['name'] }}
                                @if($sub['is_optional'])
                                <span class="text-[9px] bg-amber-400 text-slate-950 px-1 rounded ml-0.5">৪র্থ</span>
                                @endif
                            </div>
                            <div class="text-[10px] text-slate-300 font-normal mt-0.5">
                                পূর্ণ: {{ $sub['full_marks'] }} | সর্ব: {{ $sub['highest_marks'] }}
                            </div>
                        </th>
                        @endforeach
                        <th class="px-3 py-3 border border-slate-700 text-center">মোট</th>
                        <th class="px-3 py-3 border border-slate-700 text-center">%</th>
                        <th class="px-3 py-3 border border-slate-700 text-center">GPA</th>
                        <th class="px-3 py-3 border border-slate-700 text-center">গ্রেড</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($report['rows'] as $row)
                    <tr class="hover:bg-emerald-50/40 even:bg-slate-50/50">
                        <td class="px-3 py-2.5 border border-slate-200 text-center font-black text-slate-800 sticky left-0 bg-white">
                            #{{ $row['class_merit_rank'] }}
                        </td>
                        <td class="px-3 py-2.5 border border-slate-200 text-center font-mono font-bold">{{ $row['roll_number'] }}</td>
                        <td class="px-3 py-2.5 border border-slate-200">
                            <div class="font-bold text-slate-900">{{ $row['student_name'] }}</div>
                            <div class="text-[10px] text-slate-400">{{ $row['section_name'] }}</div>
                        </td>
                        @foreach($report['subjects'] as $sub)
                        @php $cell = $row['marks_by_subject'][$sub['name']] ?? null; @endphp
                        <td class="px-2.5 py-2 border border-slate-200 text-center">
                            @if($cell)
                            <div class="font-bold {{ $cell['passed'] ? 'text-slate-900' : 'text-rose-600' }}">
                                {{ $cell['obtained_marks'] }}
                                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded ml-0.5 {{ $cell['grade'] === 'F' ? 'bg-rose-100 text-rose-700' : 'bg-emerald-50 text-emerald-700' }}">
                                    {{ $cell['grade'] }}
                                </span>
                            </div>
                            @if($cell['theory_marks'] > 0 || $cell['practical_marks'] > 0 || $cell['internal_marks'] > 0)
                            <div class="text-[9px] text-slate-400 mt-0.5">
                                ত:{{ $cell['theory_marks'] }} ব্য:{{ $cell['practical_marks'] }} অ:{{ $cell['internal_marks'] }}
                            </div>
                            @endif
                            @else
                            <span class="text-slate-300">—</span>
                            @endif
                        </td>
                        @endforeach
                        <td class="px-3 py-2.5 border border-slate-200 text-center font-black text-slate-900">
                            {{ $row['total_obtained'] }}<span class="text-[10px] text-slate-400 font-normal">/{{ $row['total_possible'] }}</span>
                        </td>
                        <td class="px-3 py-2.5 border border-slate-200 text-center font-semibold">{{ $row['percentage'] }}%</td>
                        <td class="px-3 py-2.5 border border-slate-200 text-center font-black {{ $row['status'] === 'passed' ? 'text-emerald-700' : 'text-rose-600' }}">
                            {{ number_format($row['gpa'], 2) }}
                        </td>
                        <td class="px-3 py-2.5 border border-slate-200 text-center font-bold">
                            <span class="px-2 py-0.5 rounded {{ $row['grade'] === 'F' ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-800' }}">
                                {{ $row['grade'] }}
                            </span>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

    <!-- ============================================================== -->
    <!-- TAB 3: BULK SPREADSHEET MARKS ENTRY                            -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'bulk'" style="display: none;" class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <form method="POST" action="{{ route('institution.result-engine.bulk-marks') }}">
            @csrf
            <input type="hidden" name="exam_id" value="{{ $selectedExam->id }}">
            <input type="hidden" name="subject_id" :value="bulkSubjectId">

            <div class="p-4 sm:p-5 border-b border-slate-200 bg-slate-50/70 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                            <i class="fa-solid fa-table-list text-emerald-600"></i>
                            <span>দ্রুত স্প্রেডশিট নম্বর এন্ট্রি (Bulk Marks Entry)</span>
                        </h3>
                        <p class="text-[11px] text-slate-500">একটি বিষয় নির্বাচন করে পুরো শ্রেণির তত্ত্বীয়, ব্যবহারিক ও অভ্যন্তরীণ নম্বর একসাথে দিন — সংরক্ষণের সাথে সাথেই রেজাল্ট ইঞ্জিন মেধাক্রম আপডেট করবে।</p>
                    </div>
                    <span class="text-xs font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 px-3 py-1 rounded-full">
                        শ্রেণি: {{ $selectedExam->academicClass?->name ?? 'N/A' }} ({{ $classStudents->count() }} জন)
                    </span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                    <div class="sm:col-span-4">
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">বিষয় তালিকা থেকে বাছাই</label>
                        <select x-model="bulkSubjectId" @change="onSubjectSelectChange()" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-800">
                            <option value="">-- কাস্টম বিষয় লিখুন --</option>
                            @foreach($subjects as $sub)
                            <option value="{{ $sub->id }}">{{ $sub->name }} ({{ $sub->full_marks }} নম্বর)</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="sm:col-span-5">
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">বিষয়ের নাম *</label>
                        <input type="text" name="subject_name" x-model="bulkSubjectName" @input="loadBulkRows()" required
                               placeholder="যেমন: বাংলা ১ম পত্র বা সাধারণ গণিত"
                               class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-emerald-500">
                    </div>

                    <div class="sm:col-span-3">
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">পূর্ণমান (Full Marks) *</label>
                        <input type="number" name="total_marks" x-model="bulkTotalMarks" min="1" max="500" step="1" required
                               class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-bold text-slate-900 focus:ring-2 focus:ring-emerald-500">
                    </div>
                </div>

                @if($classStudents->isNotEmpty())
                <div class="rounded-xl border border-indigo-200 bg-indigo-50/60 p-3 flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <div class="text-[11px] text-indigo-900">
                        <div class="font-bold flex items-center gap-1.5"><i class="fa-solid fa-file-excel text-emerald-600"></i> Excel থেকে নম্বর আপলোড</div>
                        <div class="text-indigo-800/80">১) টেমপ্লেট ডাউনলোড করুন → ২) Excel-এ নম্বর বসিয়ে <strong>CSV UTF-8</strong> হিসেবে সেভ করুন → ৩) আপলোড করুন → ৪) টেবিল যাচাই করে নিচের সেভ বাটনে চাপুন।</div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <button type="button" @click="downloadMarksTemplate()"
                                class="px-3 py-2 rounded-xl border border-indigo-300 bg-white text-indigo-700 hover:bg-indigo-100 font-bold text-xs flex items-center gap-1.5 transition">
                            <i class="fa-solid fa-download"></i> টেমপ্লেট ডাউনলোড
                        </button>
                        <label class="px-3 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs flex items-center gap-1.5 cursor-pointer transition">
                            <i class="fa-solid fa-upload"></i> ফাইল আপলোড (CSV)
                            <input type="file" accept=".csv,.txt,text/csv" class="hidden" @change="importMarksFile($event)">
                        </label>
                    </div>
                </div>

                <template x-if="importReport">
                    <div class="rounded-xl border p-3 text-[11px] space-y-1"
                         :class="importReport.error ? 'border-rose-200 bg-rose-50 text-rose-800' : 'border-emerald-200 bg-emerald-50 text-emerald-900'">
                        <div class="flex items-start justify-between gap-2">
                            <div class="font-bold" x-text="importReport.error ? importReport.error : (importReport.matched + ' জন শিক্ষার্থীর নম্বর টেবিলে বসানো হয়েছে (' + importReport.fileName + ')। যাচাই করে নিচের সেভ বাটনে চাপুন — সেভ না করা পর্যন্ত কিছু সংরক্ষিত হয়নি।')"></div>
                            <button type="button" @click="importReport = null" class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark"></i></button>
                        </div>
                        <div x-show="importReport.unmatched.length" class="text-amber-700"
                             x-text="'শিক্ষার্থী মেলেনি (ফাইলের সারি নং): ' + importReport.unmatched.join(', ')"></div>
                        <div x-show="importReport.invalid.length" class="text-rose-700"
                             x-text="'ভুল বা পূর্ণমানের বেশি নম্বর, বাদ দেওয়া হয়েছে (সারি নং): ' + importReport.invalid.join(', ')"></div>
                    </div>
                </template>
                @endif
            </div>

            @if($classStudents->isEmpty())
            <div class="p-10 text-center text-xs text-slate-500">
                এই পরীক্ষার শ্রেণিতে কোনো শিক্ষার্থী পাওয়া যায়নি। প্রথমে শিক্ষার্থী ভর্তি করুন।
            </div>
            @else
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-100 text-slate-600 font-bold border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3 w-20">রোল</th>
                            <th class="px-4 py-3">শিক্ষার্থীর নাম ও শাখা</th>
                            <th class="px-3 py-3 text-center w-28">তত্ত্বীয় (CQ)</th>
                            <th class="px-3 py-3 text-center w-28">ব্যবহারিক</th>
                            <th class="px-3 py-3 text-center w-28">অভ্যন্তরীণ/MCQ</th>
                            <th class="px-3 py-3 text-center w-32">মোট প্রাপ্ত নম্বর</th>
                            <th class="px-3 py-3 text-center w-24">লাইভ গ্রেড</th>
                            <th class="px-3 py-3 text-center w-20">GP</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="(row, idx) in bulkRows" :key="row.student_id">
                            <tr class="hover:bg-emerald-50/30">
                                <td class="px-4 py-2.5 font-mono font-bold text-slate-800">
                                    <input type="hidden" :name="'rows[' + idx + '][student_id]'" :value="row.student_id">
                                    <span x-text="row.roll_number"></span>
                                </td>
                                <td class="px-4 py-2.5">
                                    <div class="font-bold text-slate-900" x-text="row.name"></div>
                                    <div class="text-[10px] text-slate-400" x-text="'শাখা: ' + row.section_name"></div>
                                </td>
                                <td class="px-2 py-2">
                                    <input type="number" step="0.5" min="0" :max="bulkTotalMarks"
                                           :name="'rows[' + idx + '][theory_marks]'"
                                           x-model="row.theory_marks" @input="recalcRowTotal(row)"
                                           placeholder="0"
                                           class="w-full text-center rounded-lg border border-slate-300 px-2 py-1.5 text-xs focus:ring-2 focus:ring-emerald-500">
                                </td>
                                <td class="px-2 py-2">
                                    <input type="number" step="0.5" min="0" :max="bulkTotalMarks"
                                           :name="'rows[' + idx + '][practical_marks]'"
                                           x-model="row.practical_marks" @input="recalcRowTotal(row)"
                                           placeholder="0"
                                           class="w-full text-center rounded-lg border border-slate-300 px-2 py-1.5 text-xs focus:ring-2 focus:ring-emerald-500">
                                </td>
                                <td class="px-2 py-2">
                                    <input type="number" step="0.5" min="0" :max="bulkTotalMarks"
                                           :name="'rows[' + idx + '][internal_marks]'"
                                           x-model="row.internal_marks" @input="recalcRowTotal(row)"
                                           placeholder="0"
                                           class="w-full text-center rounded-lg border border-slate-300 px-2 py-1.5 text-xs focus:ring-2 focus:ring-emerald-500">
                                </td>
                                <td class="px-2 py-2">
                                    <input type="number" step="0.5" min="0" :max="bulkTotalMarks"
                                           :name="'rows[' + idx + '][obtained_marks]'"
                                           x-model="row.obtained_marks"
                                           placeholder="মোট"
                                           class="w-full text-center rounded-lg border border-emerald-300 bg-emerald-50/40 px-2 py-1.5 text-xs font-black text-slate-900 focus:ring-2 focus:ring-emerald-500">
                                </td>
                                <td class="px-2 py-2 text-center">
                                    <span class="px-2.5 py-1 rounded-lg font-bold text-[11px]"
                                          :class="previewGrade(row.obtained_marks).passed === false ? 'bg-rose-100 text-rose-700' : (previewGrade(row.obtained_marks).passed === true ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-400')"
                                          x-text="previewGrade(row.obtained_marks).grade"></span>
                                </td>
                                <td class="px-2 py-2 text-center font-bold text-slate-700" x-text="previewGrade(row.obtained_marks).gp"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div class="p-4 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="text-[11px] text-slate-500">
                    <i class="fa-solid fa-circle-info text-emerald-600 mr-1"></i>
                    ফাঁকা রাখা শিক্ষার্থীদের নম্বর পরিবর্তিত হবে না। সেভ করার সাথে সাথেই সকল শিক্ষার্থীর GPA ও মেধাক্রম স্বয়ংক্রিয়ভাবে রিক্যালকুলেট হবে।
                </div>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-sm flex items-center justify-center gap-2 transition">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span>সকল নম্বর সংরক্ষণ ও ইঞ্জিন আপডেট করুন</span>
                </button>
            </div>
            @endif
        </form>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 4: ANALYTICS & SUBJECT PERFORMANCE                         -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'analytics'" style="display: none;" class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <!-- Grade Distribution -->
        <div class="lg:col-span-5 bg-white p-5 rounded-2xl border border-slate-200 shadow-xs space-y-4">
            <div>
                <h3 class="text-sm font-bold text-slate-900">গ্রেড ডিস্ট্রিবিউশন (Grade Distribution)</h3>
                <p class="text-[11px] text-slate-500">মোট {{ $report['kpis']['total_students'] }} জন শিক্ষার্থীর গ্রেডভিত্তিক বিভাজন</p>
            </div>

            <div class="space-y-3">
                @foreach($report['grade_distribution'] as $gd)
                @php
                    $barColor = match($gd['grade']) {
                        'A+', 'Star' => 'bg-emerald-500',
                        'A', '1st' => 'bg-teal-500',
                        'A-', 'B+', '2nd' => 'bg-indigo-500',
                        'B', 'B-' => 'bg-blue-500',
                        'C+', 'C', '3rd' => 'bg-amber-500',
                        'D' => 'bg-orange-500',
                        default => 'bg-rose-500',
                    };
                @endphp
                <div class="space-y-1">
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-bold text-slate-800">গ্রেড {{ $gd['grade'] }}</span>
                        <span class="font-semibold text-slate-600">{{ $gd['count'] }} জন ({{ $gd['percentage'] }}%)</span>
                    </div>
                    <div class="w-full h-2.5 rounded-full bg-slate-100 overflow-hidden">
                        <div class="h-full rounded-full {{ $barColor }} transition-all" style="width: {{ min(100, $gd['percentage']) }}%"></div>
                    </div>
                </div>
                @endforeach
            </div>
        </div>

        <!-- Subject-wise Analytics -->
        <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="p-4 sm:p-5 border-b border-slate-200">
                <h3 class="text-sm font-bold text-slate-900">বিষয়ভিত্তিক পারফরম্যান্স বিশ্লেষণ</h3>
                <p class="text-[11px] text-slate-500">প্রতিটি বিষয়ের পাসের হার, সর্বোচ্চ, সর্বনিম্ন ও গড় নম্বর</p>
            </div>

            @if(empty($report['subject_analytics']))
            <div class="p-8 text-center text-xs text-slate-500">বিশ্লেষণের জন্য এখনো কোনো বিষয়ভিত্তিক নম্বর নেই।</div>
            @else
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3">বিষয়</th>
                            <th class="px-3 py-3 text-center">পরীক্ষার্থী</th>
                            <th class="px-3 py-3 text-center">উত্তীর্ণ / ফেল</th>
                            <th class="px-3 py-3 text-center">পাসের হার</th>
                            <th class="px-3 py-3 text-center">সর্বোচ্চ</th>
                            <th class="px-3 py-3 text-center">সর্বনিম্ন</th>
                            <th class="px-3 py-3 text-center">গড়</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($report['subject_analytics'] as $sa)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-bold text-slate-900">
                                {{ $sa['subject_name'] }}
                                @if($sa['is_optional'])
                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 ml-1">ঐচ্ছিক</span>
                                @endif
                            </td>
                            <td class="px-3 py-3 text-center font-semibold text-slate-700">{{ $sa['appeared'] }}</td>
                            <td class="px-3 py-3 text-center">
                                <span class="text-emerald-700 font-bold">{{ $sa['passed'] }}</span>
                                <span class="text-slate-300 mx-0.5">/</span>
                                <span class="text-rose-600 font-bold">{{ $sa['failed'] }}</span>
                            </td>
                            <td class="px-3 py-3 text-center">
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $sa['pass_rate'] >= 80 ? 'bg-emerald-100 text-emerald-800' : ($sa['pass_rate'] >= 50 ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-700') }}">
                                    {{ $sa['pass_rate'] }}%
                                </span>
                            </td>
                            <td class="px-3 py-3 text-center font-bold text-emerald-700">{{ $sa['highest'] }}</td>
                            <td class="px-3 py-3 text-center font-semibold text-rose-600">{{ $sa['lowest'] }}</td>
                            <td class="px-3 py-3 text-center font-bold text-indigo-700">{{ $sa['average'] }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 5: COMBINED MULTI-EXAM WEIGHTED RESULT ENGINE              -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'combined'" style="display: none;" class="space-y-5">
        <form method="GET" action="{{ route('institution.result-engine') }}" class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs space-y-4">
            <input type="hidden" name="exam_id" value="{{ $selectedExam->id }}">
            <input type="hidden" name="tab" value="combined">

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">কম্বাইন্ড রেজাল্ট ইঞ্জিন (একাধিক পরীক্ষার সমন্বিত ফলাফল)</h3>
                    <p class="text-[11px] text-slate-500">যেমন: অর্ধবার্ষিক ৩০% + বার্ষিক ৭০% অথবা ক্লাস টেস্ট ২০% + মূল পরীক্ষা ৮০% ওয়েট দিয়ে সমন্বিত মেধাতালিকা তৈরি করুন।</p>
                </div>
                <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs shadow-xs flex items-center gap-1.5 transition shrink-0">
                    <i class="fa-solid fa-wand-magic-sparkles"></i>
                    <span>সমন্বিত ফলাফল গণনা করুন</span>
                </button>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                @foreach($exams as $ex)
                <div class="p-3 rounded-xl border border-slate-200 bg-slate-50/70 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="text-xs font-bold text-slate-900 truncate">{{ $ex->title }}</div>
                        <div class="text-[11px] text-slate-500">{{ $ex->academicClass?->name ?? 'সকল শ্রেণি' }} • {{ $ex->exam_results_count }} রেকর্ড</div>
                    </div>
                    <div class="w-24 shrink-0">
                        <label class="block text-[10px] font-semibold text-slate-500 text-right">ওয়েট (%)</label>
                        <input type="number" min="0" max="100" step="1"
                               name="combine_weights[{{ $ex->id }}]"
                               value="{{ $combineWeightsInput[$ex->id] ?? '' }}"
                               placeholder="0"
                               class="w-full text-center rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs font-bold text-slate-900">
                    </div>
                </div>
                @endforeach
            </div>
        </form>

        @if($combinedReport && !empty($combinedReport['rows']))
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="p-4 border-b border-slate-200 flex items-center justify-between flex-wrap gap-2">
                <div>
                    <h4 class="text-sm font-bold text-slate-900">সমন্বিত মেধাতালিকা (Combined Merit List)</h4>
                    <div class="flex flex-wrap gap-1.5 mt-1">
                        @foreach($combinedReport['exams'] as $cex)
                        <span class="px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 border border-indigo-200 text-[11px] font-bold">
                            {{ $cex['title'] }} ({{ $cex['normalized_percent'] }}%)
                        </span>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3 text-center">চূড়ান্ত ক্রম</th>
                            <th class="px-4 py-3">রোল</th>
                            <th class="px-4 py-3">শিক্ষার্থী</th>
                            @foreach($combinedReport['exams'] as $cex)
                            <th class="px-3 py-3 text-center">{{ $cex['title'] }} ({{ $cex['normalized_percent'] }}%)</th>
                            @endforeach
                            <th class="px-4 py-3 text-center">সমন্বিত %</th>
                            <th class="px-4 py-3 text-center">চূড়ান্ত GPA</th>
                            <th class="px-4 py-3 text-center">চূড়ান্ত গ্রেড</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($combinedReport['rows'] as $crow)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 text-center font-black">#{{ $crow['rank'] }}</td>
                            <td class="px-4 py-3 font-mono font-bold">{{ $crow['roll_number'] }}</td>
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900">{{ $crow['student_name'] }}</div>
                                <div class="text-[10px] text-slate-400">{{ $crow['class_name'] }} • {{ $crow['section_name'] }}</div>
                            </td>
                            @foreach($combinedReport['exams'] as $cex)
                            @php $bd = $crow['exam_breakdowns'][$cex['id']] ?? null; @endphp
                            <td class="px-3 py-3 text-center">
                                @if($bd && $bd['present'])
                                <div class="font-bold text-slate-800">{{ $bd['percentage'] }}%</div>
                                <div class="text-[10px] text-slate-400">GPA {{ number_format($bd['gpa'], 2) }}</div>
                                @else
                                <span class="text-slate-300">—</span>
                                @endif
                            </td>
                            @endforeach
                            <td class="px-4 py-3 text-center font-bold text-slate-900">{{ $crow['final_percentage'] }}%</td>
                            <td class="px-4 py-3 text-center font-black {{ $crow['status'] === 'passed' ? 'text-emerald-700' : 'text-rose-600' }}">
                                {{ number_format($crow['final_gpa'], 2) }}
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span class="px-2.5 py-1 rounded-lg font-bold text-[11px] {{ $crow['final_grade'] === 'F' ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-800' }}">
                                    {{ $crow['final_grade'] }}
                                </span>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif
    </div>
    @endif

    <!-- ============================================================== -->
    <!-- PUBLISH / UNPUBLISH MODAL                                      -->
    <!-- ============================================================== -->
    @if($selectedExam)
    <div x-show="publishModal" style="display: none;" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
        <div @click.away="publishModal = false" class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-md w-full overflow-hidden">
            <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                <h3 class="text-base font-black text-slate-900">
                    {{ $isPublished ? 'ফলাফল আনপাবলিশ করুন' : 'ফলাফল আনুষ্ঠানিকভাবে প্রকাশ করুন' }}
                </h3>
                <button type="button" @click="publishModal = false" class="text-slate-400 hover:text-slate-600">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>
            <form method="POST" action="{{ route('institution.result-engine.publish') }}" class="p-5 space-y-4">
                @csrf
                <input type="hidden" name="exam_id" value="{{ $selectedExam->id }}">
                <input type="hidden" name="publish" value="{{ $isPublished ? '0' : '1' }}">

                <div class="p-3.5 rounded-2xl {{ $isPublished ? 'bg-amber-50 border border-amber-200 text-amber-900' : 'bg-emerald-50 border border-emerald-200 text-emerald-900' }} text-xs space-y-1">
                    <div class="font-bold">{{ $selectedExam->title }} ({{ $selectedExam->academicClass?->name }})</div>
                    <p class="text-[11px]">
                        @if($isPublished)
                        আনপাবলিশ করলে ফলাফলটি খসড়া (Draft) অবস্থায় ফিরে যাবে এবং প্রয়োজনীয় সংশোধন করা যাবে।
                        @else
                        প্রকাশ করার আগে রেজাল্ট ইঞ্জিন স্বয়ংক্রিয়ভাবে সকল শিক্ষার্থীর গ্রেড, জিপিএ ও মেধাক্রম চূড়ান্তভাবে রিক্যালকুলেট করবে।
                        @endif
                    </p>
                </div>

                @if(! $isPublished)
                <label class="flex items-start gap-2.5 text-xs text-slate-700 cursor-pointer">
                    <input type="checkbox" name="send_notice" value="1" checked class="mt-0.5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                    <span>
                        <strong class="block text-slate-900">প্রতিষ্ঠানের নোটিশ বোর্ডে ফলাফল প্রকাশের ঘোষণা যুক্ত করুন</strong>
                        <span class="text-[11px] text-slate-500">পাসের হার ও সারসংক্ষেপসহ একটি স্বয়ংক্রিয় নোটিশ প্রকাশিত হবে।</span>
                    </span>
                </label>
                @endif

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" @click="publishModal = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl {{ $isPublished ? 'bg-amber-600 hover:bg-amber-700' : 'bg-emerald-600 hover:bg-emerald-700' }} text-white text-xs font-bold shadow-sm">
                        {{ $isPublished ? 'হ্যাঁ, আনপাবলিশ করুন' : 'হ্যাঁ, প্রকাশ করুন' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

    @endif
</div>
@endsection
