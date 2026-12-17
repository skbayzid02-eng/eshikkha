@extends('layouts.institution')

@section('page_title', 'নিরাপদ ডকুমেন্ট ব্যবস্থাপনা (Student & Teacher Document Vault)')

@section('content')
@php
    $tabDatasets = [
        'student_required' => [
            'title' => 'শিক্ষার্থীর প্রয়োজনীয় কাগজপত্র',
            'subtitle' => 'জন্ম নিবন্ধন, পূর্ববর্তী প্রশংসাপত্র/TC, মার্কশিট, অভিভাবকের NID ও অন্যান্য কাগজপত্র',
            'items' => $studentDocs,
            'default_owner' => 'student',
        ],
        'teacher_certificate' => [
            'title' => 'শিক্ষকের সার্টিফিকেট',
            'subtitle' => 'শিক্ষাগত যোগ্যতার সনদ, NTRCA নিবন্ধন সনদ ও প্রশিক্ষণ সার্টিফিকেট',
            'items' => $teacherCertDocs,
            'default_owner' => 'teacher',
        ],
        'appointment_letter' => [
            'title' => 'নিয়োগপত্র ও যোগদানপত্র',
            'subtitle' => 'শিক্ষক ও স্টাফদের নিয়োগপত্র, যোগদানপত্র, চুক্তিপত্র ও পদোন্নতি আদেশ',
            'items' => $appointmentDocs,
            'default_owner' => 'teacher',
        ],
        'other_important' => [
            'title' => 'অন্যান্য গুরুত্বপূর্ণ ডকুমেন্ট',
            'subtitle' => 'প্রতিষ্ঠানের স্বীকৃতিপত্র, বোর্ড অনুমোদন, পরিচালনা কমিটি, অডিট রিপোর্ট ও জরুরি নথি',
            'items' => $otherDocs,
            'default_owner' => 'institution',
        ],
    ];
@endphp

<div class="space-y-6" x-data="{
    activeTab: @js($activeTab),
    searchQuery: '',
    uploadModal: false,
    uploadCategory: @js($activeTab),
    uploadOwnerType: 'student',

    openUploadModal(category = 'student_required', ownerType = 'student') {
        this.uploadCategory = category;
        this.uploadOwnerType = ownerType;
        this.uploadModal = true;
    },

    matchesSearch(text) {
        const q = this.searchQuery.trim().toLowerCase();
        if (!q) return true;
        return String(text || '').toLowerCase().includes(q);
    }
}">

    @if(session('error'))
    <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl text-sm font-semibold flex items-center gap-2.5">
        <i class="fa-solid fa-triangle-exclamation text-rose-600"></i>
        <span>{{ session('error') }}</span>
    </div>
    @endif

    @if($errors->any())
    <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl text-sm">
        <div class="font-bold mb-1"><i class="fa-solid fa-circle-exclamation mr-1"></i>দয়া করে নিচের তথ্যগুলো সঠিকভাবে পূরণ করুন:</div>
        <ul class="list-disc list-inside text-xs space-y-0.5">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- ============================================================== -->
    <!-- TOP HEADER & QUICK ACTIONS                                     -->
    <!-- ============================================================== -->
    <div class="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs flex flex-col xl:flex-row xl:items-center justify-between gap-4">
        <div class="flex items-center gap-3.5">
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-emerald-600 to-slate-800 text-white flex items-center justify-center text-xl shadow-md shadow-emerald-500/20 shrink-0">
                <i class="fa-solid fa-vault fa-folder-closed"></i>
            </div>
            <div>
                <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">শিক্ষার্থী ও শিক্ষকের ডকুমেন্ট ব্যবস্থাপনা (Document Vault)</h2>
                <p class="text-xs text-slate-500 mt-0.5">শিক্ষার্থীর প্রয়োজনীয় কাগজপত্র, শিক্ষকের সার্টিফিকেট, নিয়োগপত্র এবং অন্যান্য গুরুত্বপূর্ণ ডকুমেন্ট নিরাপদে সংরক্ষণ</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="openUploadModal('student_required', 'student')"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-cloud-arrow-up text-xs"></i>
                <span>+ নিরাপদ ডকুমেন্ট আপলোড</span>
            </button>

            <a href="{{ route('institution.documents.print') }}" target="_blank"
               class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 flex items-center gap-1.5 transition">
                <i class="fa-solid fa-print text-xs"></i>
                <span>ডকুমেন্ট রেজিস্টার প্রিন্ট</span>
            </a>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- SECURITY VAULT ASSURANCE BANNER                                -->
    <!-- ============================================================== -->
    <div class="bg-gradient-to-r from-slate-900 to-emerald-950 text-white rounded-2xl p-4 flex flex-col md:flex-row md:items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-emerald-500/20 text-emerald-300 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-shield-halved text-lg"></i>
            </div>
            <div>
                <div class="text-sm font-bold">সুরক্ষিত প্রাইভেট ডকুমেন্ট ভল্ট সক্রিয়</div>
                <div class="text-xs text-slate-300">সকল ফাইল পাবলিক ওয়েব ডিরেক্টরির বাইরে প্রাইভেট স্টোরেজে UUID নামকরণ, SHA-256 চেকসাম ও টেন্যান্ট-সুরক্ষিত ডাউনলোড নিয়ন্ত্রণে সংরক্ষিত।</div>
            </div>
        </div>
        <div class="text-xs font-mono text-emerald-300 shrink-0">
            মোট ব্যবহৃত: <strong>{{ $stats['total_size_mb'] }} MB</strong>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- KPI SUMMARY CARDS                                              -->
    <!-- ============================================================== -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>শিক্ষার্থীর কাগজপত্র</span>
                <i class="fa-solid fa-user-graduate text-sky-600"></i>
            </div>
            <div class="text-2xl font-black text-sky-700 mt-1.5">{{ $stats['student_docs_count'] }} <span class="text-xs font-semibold text-slate-400">টি</span></div>
            <div class="text-[11px] text-slate-500 mt-1">জন্ম নিবন্ধন, TC, মার্কশিট</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>শিক্ষকের সার্টিফিকেট</span>
                <i class="fa-solid fa-certificate text-indigo-600"></i>
            </div>
            <div class="text-2xl font-black text-indigo-700 mt-1.5">{{ $stats['teacher_certs_count'] }} <span class="text-xs font-semibold text-slate-400">টি</span></div>
            <div class="text-[11px] text-slate-500 mt-1">একাডেমিক, NTRCA, ট্রেনিং</div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>নিয়োগপত্র ও অন্যান্য</span>
                <i class="fa-solid fa-file-contract text-amber-600"></i>
            </div>
            <div class="text-2xl font-black text-amber-600 mt-1.5">{{ $stats['appointments_count'] }} <span class="text-sm font-bold text-slate-500">/ {{ $stats['other_docs_count'] }}</span></div>
            <div class="text-[11px] text-slate-500 mt-1">নিয়োগপত্র: <strong>{{ $stats['appointments_count'] }}</strong> &bull; অন্যান্য: <strong>{{ $stats['other_docs_count'] }}</strong></div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                <span>যাচাইকৃত ডকুমেন্ট</span>
                <i class="fa-solid fa-circle-check text-emerald-600"></i>
            </div>
            <div class="text-2xl font-black text-emerald-700 mt-1.5">{{ $stats['verified_count'] }} <span class="text-xs font-semibold text-slate-400">/ {{ $stats['total_documents'] }}</span></div>
            <div class="text-[11px] text-slate-500 mt-1">মোট সংরক্ষিত ফাইল: <strong>{{ $stats['total_documents'] }}</strong> টি</div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- NAVIGATION TABS & SEARCH                                       -->
    <!-- ============================================================== -->
    <div class="bg-white rounded-2xl border border-slate-200 p-2 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-1.5">
            <button type="button" @click="activeTab = 'student_required'"
                    :class="activeTab === 'student_required' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-user-graduate"></i>
                <span>শিক্ষার্থীর কাগজপত্র ({{ $studentDocs->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'teacher_certificate'"
                    :class="activeTab === 'teacher_certificate' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-certificate"></i>
                <span>শিক্ষকের সার্টিফিকেট ({{ $teacherCertDocs->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'appointment_letter'"
                    :class="activeTab === 'appointment_letter' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-file-signature"></i>
                <span>নিয়োগপত্র ({{ $appointmentDocs->count() }})</span>
            </button>

            <button type="button" @click="activeTab = 'other_important'"
                    :class="activeTab === 'other_important' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-folder-open"></i>
                <span>অন্যান্য ডকুমেন্ট ({{ $otherDocs->count() }})</span>
            </button>
        </div>

        <div class="relative w-full lg:w-64">
            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
            <input type="text" x-model="searchQuery" placeholder="ডকুমেন্ট, নাম বা নম্বর খুঁজুন..."
                   class="w-full pl-8 pr-3 py-2 text-xs rounded-xl border border-slate-200 focus:border-emerald-500 focus:ring-emerald-500">
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- DOCUMENT CATEGORY TABS                                         -->
    <!-- ============================================================== -->
    @foreach($tabDatasets as $tabKey => $tabInfo)
    <div x-show="activeTab === @js($tabKey)" x-cloak class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">{{ $tabInfo['title'] }}</h3>
                <p class="text-xs text-slate-500">{{ $tabInfo['subtitle'] }}</p>
            </div>
            <button type="button" @click="openUploadModal(@js($tabKey), @js($tabInfo['default_owner']))"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white">
                <i class="fa-solid fa-upload mr-1"></i>নতুন আপলোড
            </button>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="px-4 py-3 font-bold">ডকুমেন্টের শিরোনাম ও নম্বর</th>
                        <th class="px-4 py-3 font-bold">মালিক (শিক্ষার্থী / শিক্ষক / প্রতিষ্ঠান)</th>
                        <th class="px-4 py-3 font-bold">ফাইল ও নিরাপত্তা</th>
                        <th class="px-4 py-3 font-bold">যাচাই অবস্থা</th>
                        <th class="px-4 py-3 font-bold text-right">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($tabInfo['items'] as $doc)
                    <tr x-show="matchesSearch(@js($doc->title.' '.$doc->document_number.' '.$doc->ownerDisplayName().' '.$doc->original_name))" class="hover:bg-slate-50/80">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $doc->title }}</div>
                            <div class="text-[11px] text-slate-500">
                                @if($doc->document_number) নং: <span class="font-mono font-semibold">{{ $doc->document_number }}</span> &bull; @endif
                                আপলোড: {{ $doc->created_at?->format('d M Y') }}
                                @if($doc->expiry_date) &bull; মেয়াদ: {{ $doc->expiry_date->format('d M Y') }} @endif
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-800">{{ $doc->ownerDisplayName() }}</div>
                            <div class="text-[11px] text-slate-500">{{ $doc->ownerTypeLabel() }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-mono text-[11px] text-slate-700 truncate max-w-[200px]" title="{{ $doc->original_name }}">{{ $doc->original_name }}</div>
                            <div class="text-[10px] text-slate-500">
                                {{ $doc->formattedSize() }}
                                @if($doc->sha256_checksum) &bull; SHA256: <span class="font-mono">{{ substr($doc->sha256_checksum, 0, 10) }}...</span> @endif
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            @if($doc->is_verified)
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"><i class="fa-solid fa-shield-check mr-1"></i>যাচাইকৃত</span>
                            @else
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200">অযাচাইকৃত</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <a href="{{ route('institution.documents.download', $doc) }}"
                                   class="px-2.5 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-bold" title="নিরাপদ ডাউনলোড">
                                    <i class="fa-solid fa-download mr-1"></i>ডাউনলোড
                                </a>
                                <form method="POST" action="{{ route('institution.documents.verify', $doc) }}">
                                    @csrf
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg font-bold {{ $doc->is_verified ? 'bg-amber-50 text-amber-700 hover:bg-amber-100' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100' }}">
                                        {{ $doc->is_verified ? 'বাতিল' : 'যাচাই' }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('institution.documents.destroy', $doc) }}" onsubmit="return confirm('এই ডকুমেন্ট ও প্রাইভেট ফাইলটি স্থায়ীভাবে মুছে ফেলবেন?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2 py-1.5 rounded-lg text-rose-600 hover:bg-rose-50 font-bold"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-4 py-10 text-center text-slate-400">এই ক্যাটাগরিতে এখনো কোনো ডকুমেন্ট আপলোড করা হয়নি।</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endforeach

    <!-- ============================================================== -->
    <!-- MODAL: SECURE DOCUMENT UPLOAD                                  -->
    <!-- ============================================================== -->
    <div x-show="uploadModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div @click.away="uploadModal = false" class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl max-h-[90vh] overflow-y-auto">
            <h3 class="text-lg font-black text-slate-900 mb-4">নিরাপদ ডকুমেন্ট আপলোড করুন</h3>
            <form method="POST" action="{{ route('institution.documents.store') }}" enctype="multipart/form-data" class="space-y-3 text-xs">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ডকুমেন্ট ক্যাটাগরি *</label>
                        <select name="document_category" x-model="uploadCategory" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach(\App\Models\InstitutionDocument::CATEGORIES as $cKey => $cLabel)
                                <option value="{{ $cKey }}">{{ $cLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">মালিকের ধরন *</label>
                        <select name="owner_type" x-model="uploadOwnerType" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach(\App\Models\InstitutionDocument::OWNER_TYPES as $oKey => $oLabel)
                                <option value="{{ $oKey }}">{{ $oLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div x-show="uploadOwnerType === 'student'">
                    <label class="font-bold text-slate-700 block mb-1">শিক্ষার্থী নির্বাচন করুন *</label>
                    <select name="student_id" :required="uploadOwnerType === 'student'" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="">শিক্ষার্থী নির্বাচন করুন</option>
                        @foreach($students as $st)
                            <option value="{{ $st->id }}">{{ $st->name }} ({{ $st->academicClass?->name ?? '-' }}, রোল: {{ $st->roll_number }})</option>
                        @endforeach
                    </select>
                </div>

                <div x-show="uploadOwnerType === 'teacher'">
                    <label class="font-bold text-slate-700 block mb-1">শিক্ষক / স্টাফ নির্বাচন করুন *</label>
                    <select name="teacher_id" :required="uploadOwnerType === 'teacher'" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="">শিক্ষক নির্বাচন করুন</option>
                        @foreach($teachers as $t)
                            <option value="{{ $t->id }}">{{ $t->name }} ({{ $t->designation ?? 'শিক্ষক' }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ডকুমেন্টের শিরোনাম *</label>
                        <input type="text" name="title" required placeholder="যেমন: জন্ম নিবন্ধন / নিয়োগপত্র" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ডকুমেন্ট নম্বর (ঐচ্ছিক)</label>
                        <input type="text" name="document_number" placeholder="সনদ বা স্মারক নং" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">ইস্যুর তারিখ</label>
                        <input type="date" name="issue_date" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">মেয়াদ শেষের তারিখ (ঐচ্ছিক)</label>
                        <input type="date" name="expiry_date" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <div>
                    <label class="font-bold text-slate-700 block mb-1">ফাইল নির্বাচন করুন (PDF, JPG, PNG, DOC/DOCX — সর্বোচ্চ 10MB) *</label>
                    <input type="file" name="document_file" required accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx"
                           class="w-full rounded-xl border border-slate-300 px-3 py-2 bg-slate-50">
                </div>

                <div>
                    <label class="font-bold text-slate-700 block mb-1">মন্তব্য (ঐচ্ছিক)</label>
                    <input type="text" name="notes" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>

                <label class="inline-flex items-center gap-2 font-semibold text-slate-700">
                    <input type="checkbox" name="is_confidential" value="1" checked class="rounded text-emerald-600">
                    <span>গোপনীয় (Confidential) হিসেবে প্রাইভেট ভল্টে সংরক্ষণ করুন</span>
                </label>

                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" @click="uploadModal = false" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">বাতিল</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">নিরাপদে আপলোড করুন</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
