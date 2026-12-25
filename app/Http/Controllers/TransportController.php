<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Fee;
use App\Models\Institution;
use App\Models\TransportAllocation;
use App\Models\TransportRoute;
use App\Models\TransportStop;
use App\Models\TransportVehicle;
use App\Services\ActivityLogger;
use App\Services\StudentFeeLedgerService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TransportController extends Controller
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

    /**
     * Institution Panel: Transport Management Dashboard.
     */
    public function index(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allInstitutions = Institution::orderBy('name')->get();
        $allAcademicYears = $institution->academicYears()->orderByDesc('is_current')->orderByDesc('id')->get();

        $activeTab = $request->query('tab', 'vehicles');
        if (! in_array($activeTab, ['vehicles', 'routes', 'allocations', 'fees'], true)) {
            $activeTab = 'vehicles';
        }

        $vehicles = $institution->transportVehicles()
            ->withCount(['activeAllocations', 'routes'])
            ->orderBy('bus_number')
            ->get();

        $routes = $institution->transportRoutes()
            ->with(['vehicle', 'stops'])
            ->withCount([
                'allocations as active_students_count' => fn ($q) => $q->where('status', 'active'),
            ])
            ->orderBy('name')
            ->get();

        $allocations = $institution->transportAllocations()
            ->with(['student.academicClass', 'vehicle', 'route', 'stop'])
            ->latest('id')
            ->get();

        $students = $institution->students()
            ->with(['academicClass', 'section'])
            ->where('status', 'active')
            ->orderBy('academic_class_id')
            ->orderBy('roll_number')
            ->get();

        $transportFees = Fee::where('institution_id', $institution->id)
            ->where(function ($q) {
                $q->where('invoice_no', 'like', 'TRN-%')
                    ->orWhere('title', 'like', '%পরিবহন ফি%');
            })
            ->with(['student.academicClass'])
            ->latest('id')
            ->limit(150)
            ->get();

        $totalCapacity = (int) $vehicles->sum('seat_capacity');
        $activeAllocated = $allocations->where('status', 'active')->count();

        $stats = [
            'total_vehicles' => $vehicles->count(),
            'active_vehicles' => $vehicles->where('status', 'active')->count(),
            'total_routes' => $routes->count(),
            'total_stops' => (int) $routes->sum(fn (TransportRoute $r) => $r->stops->count()),
            'active_students' => $activeAllocated,
            'total_capacity' => $totalCapacity,
            'monthly_expected_fee' => (float) $allocations->where('status', 'active')->sum('monthly_fee'),
            'collected_fee' => (float) $transportFees->sum('paid_amount'),
            'due_fee' => (float) $transportFees->sum(fn (Fee $f) => max(0.0, (float) $f->amount - (float) $f->paid_amount)),
        ];

        return view('institution.transport', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'activeTab',
            'vehicles',
            'routes',
            'allocations',
            'students',
            'transportFees',
            'stats'
        ));
    }

    /**
     * Store a new School Bus / Vehicle & Driver details.
     */
    public function storeVehicle(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $request->merge(['registration_no' => trim((string) $request->input('registration_no', ''))]);

        $validated = $request->validate([
            'bus_number' => 'required|string|max:50',
            'registration_no' => [
                'required',
                'string',
                'max:80',
                Rule::unique('transport_vehicles', 'registration_no')->where('institution_id', $institution->id),
            ],
            'vehicle_type' => 'required|in:school_bus,minibus,microbus,van',
            'seat_capacity' => 'required|integer|min:1|max:200',
            'driver_name' => 'required|string|max:255',
            'driver_phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+\-\s]{7,20}$/'],
            'driver_license_no' => 'nullable|string|max:80',
            'helper_name' => 'nullable|string|max:255',
            'helper_phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s]{7,20}$/'],
            'notes' => 'nullable|string|max:500',
        ], [
            'registration_no.unique' => 'এই রেজিস্ট্রেশন নম্বরের বাস ইতিমধ্যেই নিবন্ধিত রয়েছে।',
        ]);

        $vehicle = TransportVehicle::create([
            'institution_id' => $institution->id,
            'bus_number' => strtoupper(trim($validated['bus_number'])),
            'registration_no' => trim($validated['registration_no']),
            'vehicle_type' => $validated['vehicle_type'],
            'seat_capacity' => (int) $validated['seat_capacity'],
            'driver_name' => trim($validated['driver_name']),
            'driver_phone' => trim($validated['driver_phone']),
            'driver_license_no' => $validated['driver_license_no'] ?? null,
            'helper_name' => $validated['helper_name'] ?? null,
            'helper_phone' => $validated['helper_phone'] ?? null,
            'status' => 'active',
            'notes' => $validated['notes'] ?? null,
        ]);

        ActivityLogger::record(
            'transport',
            'transport.vehicle.created',
            "নতুন স্কুল বাস '{$vehicle->bus_number}' (চালক: {$vehicle->driver_name}) যুক্ত করা হয়েছে।",
            $vehicle,
            $institution->id,
            ['registration_no' => $vehicle->registration_no, 'seat_capacity' => $vehicle->seat_capacity],
            'success'
        );

        return redirect()
            ->route('institution.transport', ['tab' => 'vehicles'])
            ->with('success', "স্কুল বাস '{$vehicle->bus_number}' সফলভাবে যুক্ত করা হয়েছে।");
    }

    /**
     * Toggle vehicle status between active and maintenance.
     */
    public function toggleVehicleStatus(TransportVehicle $transportVehicle): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($transportVehicle->institution_id !== $institution->id) {
            abort(404);
        }

        $nextStatus = $transportVehicle->status === 'active' ? 'maintenance' : 'active';

        if ($nextStatus !== 'active' && $transportVehicle->activeAllocations()->exists()) {
            return back()->with('error', "বাস '{$transportVehicle->bus_number}'-এ সক্রিয় শিক্ষার্থী বরাদ্দ রয়েছে। নিষ্ক্রিয় করার আগে শিক্ষার্থীদের অন্য বাসে স্থানান্তর বা বরাদ্দ বাতিল করুন।");
        }

        $transportVehicle->update(['status' => $nextStatus]);

        return redirect()
            ->route('institution.transport', ['tab' => 'vehicles'])
            ->with('success', "বাস '{$transportVehicle->bus_number}' এর অবস্থা '{$transportVehicle->statusLabel()}' করা হয়েছে।");
    }

    /**
     * Delete a Vehicle (blocked if active student allocations exist).
     */
    public function destroyVehicle(TransportVehicle $transportVehicle): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($transportVehicle->institution_id !== $institution->id) {
            abort(404);
        }

        if ($transportVehicle->activeAllocations()->exists()) {
            return back()->with('error', 'এই বাসে বর্তমানে সক্রিয় শিক্ষার্থী বরাদ্দ রয়েছে — প্রথমে বরাদ্দ বাতিল করুন।');
        }

        $busNumber = $transportVehicle->bus_number;
        $transportVehicle->delete();

        return redirect()
            ->route('institution.transport', ['tab' => 'vehicles'])
            ->with('success', "স্কুল বাস '{$busNumber}' মুছে ফেলা হয়েছে।");
    }

    /**
     * Store a new Transport Route.
     */
    public function storeRoute(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'transport_vehicle_id' => 'nullable|integer|exists:transport_vehicles,id',
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:40',
            'start_point' => 'required|string|max:255',
            'end_point' => 'required|string|max:255',
            'monthly_fee' => 'required|numeric|min:0|max:100000',
            'departure_time' => 'nullable|string|max:30',
            'return_time' => 'nullable|string|max:30',
        ]);

        if (! empty($validated['transport_vehicle_id'])) {
            $institution->transportVehicles()->findOrFail($validated['transport_vehicle_id']);
        }

        $route = TransportRoute::create([
            'institution_id' => $institution->id,
            'transport_vehicle_id' => $validated['transport_vehicle_id'] ?? null,
            'name' => trim($validated['name']),
            'code' => ($validated['code'] ?? null) ? strtoupper(trim($validated['code'])) : 'RT-'.strtoupper(Str::random(3)),
            'start_point' => trim($validated['start_point']),
            'end_point' => trim($validated['end_point']),
            'monthly_fee' => (float) $validated['monthly_fee'],
            'departure_time' => $validated['departure_time'] ?? null,
            'return_time' => $validated['return_time'] ?? null,
            'status' => 'active',
        ]);

        return redirect()
            ->route('institution.transport', ['tab' => 'routes'])
            ->with('success', "রুট '{$route->name}' সফলভাবে তৈরি করা হয়েছে।");
    }

    /**
     * Delete a Transport Route.
     */
    public function destroyRoute(TransportRoute $transportRoute): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($transportRoute->institution_id !== $institution->id) {
            abort(404);
        }

        if ($transportRoute->allocations()->where('status', 'active')->exists()) {
            return back()->with('error', 'এই রুটে বর্তমানে সক্রিয় শিক্ষার্থী বরাদ্দ রয়েছে — প্রথমে বরাদ্দ বাতিল করুন।');
        }

        $name = $transportRoute->name;
        $transportRoute->delete();

        return redirect()
            ->route('institution.transport', ['tab' => 'routes'])
            ->with('success', "রুট '{$name}' মুছে ফেলা হয়েছে।");
    }

    /**
     * Add a Stoppage to a Route.
     */
    public function storeStop(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'transport_route_id' => 'required|integer|exists:transport_routes,id',
            'stop_name' => 'required|string|max:255',
            'pickup_time' => 'nullable|string|max:30',
            'drop_time' => 'nullable|string|max:30',
            'monthly_fee' => 'nullable|numeric|min:0|max:100000',
            'sort_order' => 'nullable|integer|min:1|max:200',
        ]);

        $route = $institution->transportRoutes()->findOrFail($validated['transport_route_id']);
        $nextOrder = $validated['sort_order'] ?? ($route->stops()->count() + 1);

        TransportStop::create([
            'institution_id' => $institution->id,
            'transport_route_id' => $route->id,
            'stop_name' => trim($validated['stop_name']),
            'pickup_time' => $validated['pickup_time'] ?? null,
            'drop_time' => $validated['drop_time'] ?? null,
            'monthly_fee' => isset($validated['monthly_fee']) && $validated['monthly_fee'] !== '' ? (float) $validated['monthly_fee'] : null,
            'sort_order' => (int) $nextOrder,
        ]);

        return redirect()
            ->route('institution.transport', ['tab' => 'routes'])
            ->with('success', "'{$route->name}' রুটে নতুন স্টপেজ '{$validated['stop_name']}' যুক্ত করা হয়েছে।");
    }

    /**
     * Delete a Stoppage.
     */
    public function destroyStop(TransportStop $transportStop): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($transportStop->institution_id !== $institution->id) {
            abort(404);
        }

        $transportStop->delete();

        return redirect()
            ->route('institution.transport', ['tab' => 'routes'])
            ->with('success', 'স্টপেজটি মুছে ফেলা হয়েছে।');
    }

    /**
     * Allocate a Student to a School Bus, Route & Stoppage (with Seat Capacity Enforcement).
     */
    public function storeAllocation(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'student_id' => [
                'required',
                'integer',
                Rule::exists('students', 'id')->where('institution_id', $institution->id),
            ],
            'transport_vehicle_id' => [
                'required',
                'integer',
                Rule::exists('transport_vehicles', 'id')->where('institution_id', $institution->id),
            ],
            'transport_route_id' => [
                'required',
                'integer',
                Rule::exists('transport_routes', 'id')->where('institution_id', $institution->id),
            ],
            'transport_stop_id' => [
                'nullable',
                'integer',
                Rule::exists('transport_stops', 'id')
                    ->where('institution_id', $institution->id)
                    ->where('transport_route_id', $request->input('transport_route_id')),
            ],
            'seat_no' => 'nullable|string|max:30',
            'monthly_fee' => 'nullable|numeric|min:0|max:100000',
            'start_date' => 'required|date',
            'remarks' => 'nullable|string|max:500',
        ]);

        $student = $institution->students()->findOrFail($validated['student_id']);
        $route = $institution->transportRoutes()->findOrFail($validated['transport_route_id']);

        $stop = null;
        if (! empty($validated['transport_stop_id'])) {
            $stop = $route->stops()->findOrFail($validated['transport_stop_id']);
        }

        $monthlyFee = isset($validated['monthly_fee']) && $validated['monthly_fee'] !== '' && $validated['monthly_fee'] !== null
            ? (float) $validated['monthly_fee']
            : (float) ($stop?->monthly_fee ?? $route->monthly_fee);

        // Atomic capacity, active-student, and seat-uniqueness enforcement under row lock
        $result = DB::transaction(function () use ($institution, $activeYear, $student, $route, $stop, $validated, $monthlyFee): array {
            $vehicle = TransportVehicle::where('id', $validated['transport_vehicle_id'])
                ->where('institution_id', $institution->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($vehicle->status !== 'active') {
                return ['error' => "বাস '{$vehicle->bus_number}' বর্তমানে সক্রিয় নয়।"];
            }

            $alreadyActive = TransportAllocation::where('institution_id', $institution->id)
                ->where('student_id', $student->id)
                ->where('status', 'active')
                ->exists();

            if ($alreadyActive) {
                return ['error' => "শিক্ষার্থী '{$student->name}' এর ইতিমধ্যেই একটি সক্রিয় বাস বরাদ্দ রয়েছে।"];
            }

            $activeVehicleAllocations = TransportAllocation::where('transport_vehicle_id', $vehicle->id)
                ->where('status', 'active')
                ->get(['id', 'seat_no']);

            if ($activeVehicleAllocations->count() >= $vehicle->seat_capacity) {
                return ['error' => "বাস '{$vehicle->bus_number}' এর সকল সিট ({$vehicle->seat_capacity}টি) পূর্ণ হয়ে গেছে!"];
            }

            $occupiedSeats = $activeVehicleAllocations->pluck('seat_no')->filter()->map(fn ($s) => strtoupper(trim((string) $s)))->all();
            $requestedSeat = ! empty($validated['seat_no']) ? strtoupper(trim((string) $validated['seat_no'])) : null;

            if ($requestedSeat !== null && in_array($requestedSeat, $occupiedSeats, true)) {
                return ['error' => "বাস '{$vehicle->bus_number}'-এর সিট নং '{$requestedSeat}' ইতিমধ্যেই অন্য শিক্ষার্থীর জন্য বরাদ্দ রয়েছে।"];
            }

            if ($requestedSeat === null) {
                $seq = 1;
                do {
                    $requestedSeat = 'S-'.$seq++;
                } while (in_array($requestedSeat, $occupiedSeats, true));
            }

            $allocation = TransportAllocation::create([
                'institution_id' => $institution->id,
                'academic_year_id' => $activeYear?->id,
                'student_id' => $student->id,
                'transport_vehicle_id' => $vehicle->id,
                'transport_route_id' => $route->id,
                'transport_stop_id' => $stop?->id,
                'seat_no' => $requestedSeat,
                'monthly_fee' => $monthlyFee,
                'start_date' => $validated['start_date'],
                'status' => 'active',
                'remarks' => $validated['remarks'] ?? null,
            ]);

            return ['allocation' => $allocation, 'vehicle' => $vehicle];
        });

        if (isset($result['error'])) {
            return back()->with('error', $result['error']);
        }

        $allocation = $result['allocation'];
        $vehicle = $result['vehicle'];

        ActivityLogger::record(
            'transport',
            'transport.allocation.created',
            "শিক্ষার্থী '{$student->name}' কে বাস '{$vehicle->bus_number}' ({$route->name}) এ বরাদ্দ দেওয়া হয়েছে।",
            $allocation,
            $institution->id,
            ['bus_number' => $vehicle->bus_number, 'monthly_fee' => $monthlyFee],
            'success'
        );

        return redirect()
            ->route('institution.transport', ['tab' => 'allocations'])
            ->with('success', "শিক্ষার্থী '{$student->name}' কে বাস '{$vehicle->bus_number}' (সিট: {$allocation->seat_no}) বরাদ্দ দেওয়া হয়েছে।");
    }

    /**
     * Vacate / Cancel a Student's Bus Allocation.
     */
    public function vacateAllocation(TransportAllocation $transportAllocation): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($transportAllocation->institution_id !== $institution->id) {
            abort(404);
        }

        $transportAllocation->update([
            'status' => 'vacated',
            'end_date' => now()->toDateString(),
        ]);

        return redirect()
            ->route('institution.transport', ['tab' => 'allocations'])
            ->with('success', "শিক্ষার্থী '{$transportAllocation->student?->name}' এর বাস বরাদ্দ বাতিল করা হয়েছে।");
    }

    /**
     * Generate Monthly Transport Fee Invoices for All Active Allocated Students.
     */
    public function generateMonthlyFees(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'billing_month' => 'required|string|max:30',
            'due_date' => 'required|date',
        ]);

        $monthLabel = trim($validated['billing_month']);
        $allocations = $institution->transportAllocations()
            ->with(['student', 'route'])
            ->where('status', 'active')
            ->get();

        if ($allocations->isEmpty()) {
            return back()->with('error', 'পরিবহন ফি তৈরি করার মতো কোনো সক্রিয় বাস বরাদ্দ নেই।');
        }

        $created = 0;
        $skipped = 0;

        DB::transaction(function () use ($institution, $activeYear, $allocations, $monthLabel, $validated, &$created, &$skipped): void {
            foreach ($allocations as $alloc) {
                if ((float) $alloc->monthly_fee <= 0 || ! $alloc->student) {
                    continue;
                }

                $title = "পরিবহন ফি — {$monthLabel} ({$alloc->route?->name})";

                $exists = Fee::where('institution_id', $institution->id)
                    ->where('student_id', $alloc->student_id)
                    ->where('title', $title)
                    ->exists();

                if ($exists) {
                    $skipped++;

                    continue;
                }

                Fee::create([
                    'institution_id' => $institution->id,
                    'academic_year_id' => $activeYear?->id,
                    'student_id' => $alloc->student_id,
                    'invoice_no' => 'TRN-'.date('Ym').'-'.strtoupper(Str::random(5)),
                    'title' => $title,
                    'amount' => $alloc->monthly_fee,
                    'due_date' => Carbon::parse($validated['due_date'])->toDateString(),
                    'status' => 'unpaid',
                    'paid_amount' => 0,
                ]);
                $created++;
            }
        });

        return redirect()
            ->route('institution.transport', ['tab' => 'fees'])
            ->with('success', "'{$monthLabel}' মাসের পরিবহন ফি বাবদ {$created}টি ইনভয়েস তৈরি হয়েছে".($skipped > 0 ? " ({$skipped}টি পূর্বেই তৈরি ছিল)।" : '।'));
    }

    /**
     * Collect Transport Fee Invoice and post to Institution Account Ledger.
     */
    public function collectTransportFee(Request $request, Fee $fee): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($fee->institution_id !== $institution->id) {
            abort(404);
        }

        $remaining = max(0.0, $fee->netPayableAmount() - (float) $fee->paid_amount);
        if ($remaining <= 0) {
            return back()->with('error', 'এই পরিবহন ফি ইনভয়েসটি ইতিমধ্যেই পরিশোধিত।');
        }

        $validated = $request->validate([
            'payment_method' => 'required|in:Cash,Bank,bKash,Nagad,Rocket',
            'transaction_id' => 'nullable|string|max:100',
        ]);

        $student = $fee->student;
        if ($student) {
            app(StudentFeeLedgerService::class)->collectPayment(
                $institution,
                $student,
                [
                    'fee_id' => $fee->id,
                    'category' => 'পরিবহন ফি',
                    'title' => $fee->title,
                    'received_amount' => $remaining,
                    'payment_method' => $validated['payment_method'],
                    'transaction_id' => $validated['transaction_id'] ?? ('TRNTX-'.strtoupper(Str::random(7))),
                    'academic_year_id' => $fee->academic_year_id,
                    'notes' => 'পরিবহন ফি কালেকশন থেকে স্বয়ংক্রিয় পোস্টিং',
                ],
                Auth::user()
            );
        }

        return redirect()
            ->route('institution.transport', ['tab' => 'fees'])
            ->with('success', "ইনভয়েস {$fee->invoice_no} বাবদ ৳".number_format($remaining, 0).' পরিবহন ফি আদায় ও লেজারে পোস্ট করা হয়েছে!');
    }

    /**
     * Printable Transport Roster, Routes & Stoppages Schedule, or Transport Fee Receipt.
     */
    public function print(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $mode = $request->query('mode', 'roster');
        $feeId = $request->query('fee_id');

        $fee = null;
        if ($feeId) {
            $fee = Fee::where('institution_id', $institution->id)
                ->with(['student.academicClass'])
                ->findOrFail($feeId);
        }

        $routes = $institution->transportRoutes()->with(['vehicle', 'stops'])->orderBy('name')->get();
        $allocations = $institution->transportAllocations()
            ->with(['student.academicClass', 'vehicle', 'route', 'stop'])
            ->where('status', 'active')
            ->orderBy('transport_vehicle_id')
            ->get();

        return view('institution.transport_print', compact(
            'institution',
            'mode',
            'fee',
            'routes',
            'allocations'
        ));
    }
}
