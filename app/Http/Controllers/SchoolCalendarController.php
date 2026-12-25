<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Institution;
use App\Models\Notice;
use App\Models\SchoolCalendarEvent;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SchoolCalendarController extends Controller
{
    protected function getActiveInstitution(): Institution
    {
        $user = Auth::user();

        if ($user && $user->role !== 'super_admin') {
            $institution = $user->institution_id ? Institution::find($user->institution_id) : null;
            if (! $institution) {
                abort(403, 'আপনার অ্যাকাউন্টের সাথে কোনো বৈধ শিক্ষা প্রতিষ্ঠান যুক্ত নেই।');
            }
            session(['active_institution_id' => $institution->id]);

            return $institution;
        }

        $sessionInstitutionId = session('active_institution_id');
        if ($sessionInstitutionId) {
            $institution = Institution::find($sessionInstitutionId);
            if ($institution) {
                return $institution;
            }
        }

        $default = Institution::where('status', 'active')->first() ?? Institution::firstOrFail();
        session(['active_institution_id' => $default->id]);

        return $default;
    }

    protected function getActiveAcademicYear(?Institution $institution = null): ?AcademicYear
    {
        $institution = $institution ?: $this->getActiveInstitution();

        $sessionYearId = session('active_academic_year_id');
        if ($sessionYearId) {
            $year = $institution->academicYears()->find($sessionYearId);
            if ($year) {
                return $year;
            }
        }

        $activeYear = $institution->academicYears()->where('is_current', true)->first()
            ?? $institution->academicYears()->latest('id')->first();

        if ($activeYear) {
            session(['active_academic_year_id' => $activeYear->id]);
        }

        return $activeYear;
    }

    protected function createLinkedNotice(Institution $institution, ?AcademicYear $activeYear, SchoolCalendarEvent $event): Notice
    {
        $dateText = $event->start_date->equalTo($event->end_date)
            ? $event->start_date->format('d M, Y')
            : $event->start_date->format('d M, Y').' থেকে '.$event->end_date->format('d M, Y')." ({$event->days_count} দিন)";

        $closureText = $event->is_school_closed
            ? 'উক্ত সময়ে প্রতিষ্ঠানের সকল শ্রেণি কার্যক্রম বন্ধ থাকবে।'
            : 'উক্ত দিনে নির্ধারিত সময়সূচি অনুযায়ী অনুষ্ঠান/কার্যক্রম পরিচালিত হবে।';

        $content = "এতদ্বারা {$institution->name} এর সকল শিক্ষার্থী, শিক্ষক ও অভিভাবকদের অবগতির জন্য জানানো যাচ্ছে যে, '{$event->title}' ({$event->eventTypeLabel()}) উপলক্ষে আগামী {$dateText} পর্যন্ত {$closureText}";

        if (! empty($event->description)) {
            $content .= "\n\nবিশেষ নির্দেশনা: {$event->description}";
        }

        $notice = Notice::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $activeYear?->id,
            'title' => "{$event->eventTypeLabel()} নোটিশ: {$event->title}",
            'content' => $content,
            'audience' => $event->audience === 'all' ? 'all' : $event->audience,
            'published_at' => now()->toDateString(),
            'is_pinned' => $event->is_school_closed,
            'created_by_user_id' => Auth::id(),
        ]);

        $event->update([
            'notice_id' => $notice->id,
            'notice_published_at' => now(),
        ]);

        return $notice;
    }

    /**
     * Institution Panel: School Calendar & Holiday Management Dashboard.
     */
    public function index(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allInstitutions = Institution::orderBy('name')->get();
        $allAcademicYears = $institution->academicYears()->orderByDesc('is_current')->orderByDesc('id')->get();

        $activeTab = $request->query('tab', 'calendar');
        if (! in_array($activeTab, ['calendar', 'holidays', 'events', 'notices'], true)) {
            $activeTab = 'calendar';
        }

        $selectedYear = (int) ($request->query('year') ?: now()->year);
        $yearStart = Carbon::create($selectedYear, 1, 1)->toDateString();
        $yearEnd = Carbon::create($selectedYear, 12, 31)->toDateString();

        $events = $institution->calendarEvents()
            ->with('notice')
            ->whereBetween('start_date', [$yearStart, $yearEnd])
            ->orderBy('start_date')
            ->orderBy('id')
            ->get();

        $holidays = $events->whereIn('event_type', [
            SchoolCalendarEvent::TYPE_GOVERNMENT_HOLIDAY,
            SchoolCalendarEvent::TYPE_INSTITUTION_HOLIDAY,
        ])->values();

        $specialEvents = $events->whereIn('event_type', [
            SchoolCalendarEvent::TYPE_SPECIAL_EVENT,
            SchoolCalendarEvent::TYPE_ACADEMIC_CALENDAR,
        ])->values();

        $noticeEvents = $events->filter(fn (SchoolCalendarEvent $e) => $e->notice_id !== null || $e->notice_published_at !== null)->values();

        $upcomingEvents = $events
            ->filter(fn (SchoolCalendarEvent $e) => $e->end_date->toDateString() >= now()->toDateString())
            ->take(8)
            ->values();

        $monthsBn = [
            1 => 'জানুয়ারি', 2 => 'ফেব্রুয়ারি', 3 => 'মার্চ', 4 => 'এপ্রিল',
            5 => 'মে', 6 => 'জুন', 7 => 'জুলাই', 8 => 'আগস্ট',
            9 => 'সেপ্টেম্বর', 10 => 'অক্টোবর', 11 => 'নভেম্বর', 12 => 'ডিসেম্বর',
        ];

        $eventsByMonth = [];
        foreach ($monthsBn as $mNum => $mName) {
            $eventsByMonth[$mNum] = [
                'name' => $mName,
                'items' => $events->filter(fn (SchoolCalendarEvent $e) => (int) $e->start_date->month === $mNum)->values(),
            ];
        }

        $stats = [
            'govt_holidays_count' => $events->where('event_type', SchoolCalendarEvent::TYPE_GOVERNMENT_HOLIDAY)->count(),
            'govt_holidays_days' => (int) $events->where('event_type', SchoolCalendarEvent::TYPE_GOVERNMENT_HOLIDAY)->sum('days_count'),
            'inst_holidays_count' => $events->where('event_type', SchoolCalendarEvent::TYPE_INSTITUTION_HOLIDAY)->count(),
            'inst_holidays_days' => (int) $events->where('event_type', SchoolCalendarEvent::TYPE_INSTITUTION_HOLIDAY)->sum('days_count'),
            'special_events_count' => $specialEvents->count(),
            'published_notices_count' => $noticeEvents->count(),
            'total_closed_days' => (int) $events->where('is_school_closed', true)->sum('days_count'),
        ];

        $availableYears = range(now()->year + 1, max(2024, now()->year - 2));

        return view('institution.calendar', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'activeTab',
            'selectedYear',
            'availableYears',
            'events',
            'holidays',
            'specialEvents',
            'noticeEvents',
            'upcomingEvents',
            'eventsByMonth',
            'stats'
        ));
    }

    /**
     * Store a new Holiday, Academic Calendar Item, or Special Event.
     */
    public function store(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'event_type' => 'required|in:government_holiday,institution_holiday,academic_calendar,special_event',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'is_school_closed' => 'nullable|boolean',
            'audience' => 'required|in:all,students,teachers,guardians',
            'description' => 'nullable|string|max:1500',
            'publish_notice' => 'nullable|boolean',
        ]);

        $start = Carbon::parse($validated['start_date'])->startOfDay();
        $end = Carbon::parse($validated['end_date'])->startOfDay();
        $daysCount = (int) $start->diffInDays($end) + 1;

        $duplicateExists = SchoolCalendarEvent::where('institution_id', $institution->id)
            ->when($activeYear, fn ($q) => $q->where('academic_year_id', $activeYear->id))
            ->where('title', trim($validated['title']))
            ->whereDate('start_date', $start->toDateString())
            ->exists();

        if ($duplicateExists) {
            throw ValidationException::withMessages([
                'title' => 'একই তারিখ ও শিরোনামে একটি ছুটি/ইভেন্ট ইতিমধ্যেই শিক্ষাপঞ্জিতে যুক্ত রয়েছে।',
            ]);
        }

        $isHoliday = in_array($validated['event_type'], [
            SchoolCalendarEvent::TYPE_GOVERNMENT_HOLIDAY,
            SchoolCalendarEvent::TYPE_INSTITUTION_HOLIDAY,
        ], true);

        $event = DB::transaction(function () use ($institution, $activeYear, $validated, $start, $end, $daysCount, $isHoliday, $request): SchoolCalendarEvent {
            $event = SchoolCalendarEvent::create([
                'institution_id' => $institution->id,
                'academic_year_id' => $activeYear?->id,
                'title' => trim($validated['title']),
                'event_type' => $validated['event_type'],
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'days_count' => $daysCount,
                'is_school_closed' => $request->has('is_school_closed') ? $request->boolean('is_school_closed') : $isHoliday,
                'audience' => $validated['audience'],
                'description' => $validated['description'] ?? null,
                'created_by' => Auth::user()?->name ?? 'প্রতিষ্ঠান অ্যাডমিন',
            ]);

            if ($request->boolean('publish_notice')) {
                $this->createLinkedNotice($institution, $activeYear, $event);
            }

            return $event;
        });

        ActivityLogger::record(
            'calendar',
            'calendar.event.created',
            "শিক্ষাপঞ্জিতে '{$event->title}' ({$event->eventTypeLabel()}, {$daysCount} দিন) যুক্ত করা হয়েছে।",
            $event,
            $institution->id,
            ['event_type' => $event->event_type, 'days_count' => $daysCount],
            'success'
        );

        return redirect()
            ->route('institution.calendar', [
                'tab' => $isHoliday ? 'holidays' : 'events',
                'year' => $start->year,
            ])
            ->with('success', "'{$event->title}' সফলভাবে শিক্ষাপঞ্জিতে যুক্ত হয়েছে।");
    }

    /**
     * Load Standard Bangladesh Government Holidays Preset for the Selected Year.
     */
    public function loadBangladeshHolidays(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);
        $year = (int) ($request->input('year') ?: now()->year);

        $presets = [
            ['title' => 'শহীদ দিবস ও আন্তর্জাতিক মাতৃভাষা দিবস', 'date' => "{$year}-02-21", 'desc' => 'মহান শহীদ দিবস ও আন্তর্জাতিক মাতৃভাষা দিবস উপলক্ষে সরকারি ছুটি।'],
            ['title' => 'স্বাধীনতা ও জাতীয় দিবস', 'date' => "{$year}-03-26", 'desc' => 'মহান স্বাধীনতা ও জাতীয় দিবস উপলক্ষে সরকারি ছুটি।'],
            ['title' => 'বাংলা নববর্ষ (পহেলা বৈশাখ)', 'date' => "{$year}-04-14", 'desc' => 'পহেলা বৈশাখ উপলক্ষে সরকারি ছুটি।'],
            ['title' => 'মহান মে দিবস', 'date' => "{$year}-05-01", 'desc' => 'আন্তর্জাতিক শ্রমিক দিবস উপলক্ষে সরকারি ছুটি।'],
            ['title' => 'জুলাই গণঅভ্যুত্থান দিবস', 'date' => "{$year}-08-05", 'desc' => 'জাতীয় দিবস উপলক্ষে সরকারি ছুটি।'],
            ['title' => 'মহান বিজয় দিবস', 'date' => "{$year}-12-16", 'desc' => 'মহান বিজয় দিবস উপলক্ষে সরকারি ছুটি।'],
            ['title' => 'বড়দিন (Christmas Day)', 'date' => "{$year}-12-25", 'desc' => 'শুভ বড়দিন উপলক্ষে সরকারি ছুটি।'],
        ];

        $added = 0;
        foreach ($presets as $p) {
            $exists = $institution->calendarEvents()
                ->whereDate('start_date', $p['date'])
                ->where('title', $p['title'])
                ->exists();

            if (! $exists) {
                SchoolCalendarEvent::create([
                    'institution_id' => $institution->id,
                    'academic_year_id' => $activeYear?->id,
                    'title' => $p['title'],
                    'event_type' => SchoolCalendarEvent::TYPE_GOVERNMENT_HOLIDAY,
                    'start_date' => $p['date'],
                    'end_date' => $p['date'],
                    'days_count' => 1,
                    'is_school_closed' => true,
                    'audience' => 'all',
                    'description' => $p['desc'],
                    'created_by' => Auth::user()?->name ?? 'সিস্টেম প্রিসেট',
                ]);
                $added++;
            }
        }

        return redirect()
            ->route('institution.calendar', ['tab' => 'holidays', 'year' => $year])
            ->with('success', "{$year} সালের {$added}টি বাংলাদেশ সরকারি ছুটি শিক্ষাপঞ্জিতে যুক্ত করা হয়েছে।");
    }

    /**
     * Publish an Official Holiday / Event Notice into the Institution Notice Board.
     */
    public function publishNotice(SchoolCalendarEvent $calendarEvent): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($calendarEvent->institution_id !== $institution->id) {
            abort(404);
        }

        if ($calendarEvent->notice_id) {
            return redirect()
                ->route('institution.calendar', ['tab' => 'notices', 'year' => $calendarEvent->start_date->year])
                ->with('error', 'এই ছুটি/অনুষ্ঠানের নোটিশ ইতিমধ্যেই প্রকাশিত হয়েছে।');
        }

        $activeYear = $this->getActiveAcademicYear($institution);
        $this->createLinkedNotice($institution, $activeYear, $calendarEvent);

        // Notify students, teachers, and/or guardians according to event audience
        $targetRoles = match ($calendarEvent->audience) {
            'students' => ['student'],
            'teachers' => ['teacher'],
            'guardians' => ['guardian'],
            default => ['student', 'teacher', 'guardian'],
        };

        $recipientUserIds = User::where('institution_id', $institution->id)
            ->whereIn('role', $targetRoles)
            ->where('status', 'active')
            ->pluck('id');

        if ($recipientUserIds->isNotEmpty()) {
            NotificationService::dispatchToUserIds(
                institutionId: $institution->id,
                userIds: $recipientUserIds,
                title: "শিক্ষাপঞ্জি নোটিশ: {$calendarEvent->title}",
                body: "{$calendarEvent->title} ({$calendarEvent->start_date?->toDateString()} থেকে {$calendarEvent->end_date?->toDateString()})।",
                type: 'calendar_notice',
                data: ['calendar_event_id' => $calendarEvent->id, 'screen' => 'NoticeScreen']
            );
        }

        return redirect()
            ->route('institution.calendar', ['tab' => 'notices', 'year' => $calendarEvent->start_date->year])
            ->with('success', "'{$calendarEvent->title}' এর অফিসিয়াল ছুটির নোটিশ প্রকাশিত হয়েছে!");
    }

    /**
     * Archive or restore an old Calendar Event.
     */
    public function archiveEvent(SchoolCalendarEvent $calendarEvent): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($calendarEvent->institution_id !== $institution->id) {
            abort(404);
        }

        $nextArchived = ! (bool) $calendarEvent->is_archived;
        $calendarEvent->update([
            'is_archived' => $nextArchived,
            'archived_at' => $nextArchived ? now() : null,
        ]);

        return back()->with('success', $nextArchived ? 'শিক্ষাপঞ্জির ইভেন্টটি আর্কাইভ করা হয়েছে।' : 'ইভেন্টটি আর্কাইভ থেকে পুনরুদ্ধার করা হয়েছে।');
    }

    /**
     * Delete a Calendar Event / Holiday.
     */
    public function destroy(SchoolCalendarEvent $calendarEvent): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($calendarEvent->institution_id !== $institution->id) {
            abort(404);
        }

        $year = $calendarEvent->start_date->year;
        $calendarEvent->delete();

        return redirect()
            ->route('institution.calendar', ['year' => $year])
            ->with('success', 'শিক্ষাপঞ্জির ইভেন্ট/ছুটিটি মুছে ফেলা হয়েছে।');
    }

    /**
     * Printable Annual Academic Calendar or Official Holiday Notice.
     */
    public function print(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $selectedYear = (int) ($request->query('year') ?: now()->year);
        $mode = $request->query('mode', 'annual');
        $eventId = $request->query('event_id');

        $event = null;
        if ($eventId) {
            $event = $institution->calendarEvents()->with('notice')->findOrFail($eventId);
        }

        $yearStart = Carbon::create($selectedYear, 1, 1)->toDateString();
        $yearEnd = Carbon::create($selectedYear, 12, 31)->toDateString();

        $events = $institution->calendarEvents()
            ->whereBetween('start_date', [$yearStart, $yearEnd])
            ->orderBy('start_date')
            ->get();

        return view('institution.calendar_print', compact(
            'institution',
            'selectedYear',
            'mode',
            'event',
            'events'
        ));
    }
}
