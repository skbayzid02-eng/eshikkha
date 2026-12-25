<?php

namespace App\Http\Controllers\Institution;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Institution;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

abstract class BaseInstitutionController extends Controller
{
    /**
     * Resolve the current institution context with strict tenant isolation.
     * Non-super-admin users are permanently locked to their own institution.
     */
    protected function getActiveInstitution(): Institution
    {
        $user = Auth::user();

        if ($user && $user->role !== 'super_admin') {
            $institution = $user->institution_id ? Institution::find($user->institution_id) : null;
            if (! $institution) {
                abort(403, 'আপনার অ্যাকাউন্ট কোনো প্রতিষ্ঠানের সাথে যুক্ত নেই।');
            }

            session(['active_institution_id' => $institution->id]);

            return $institution;
        }

        $id = session('active_institution_id');
        if ($id) {
            $institution = Institution::find($id);
            if ($institution) {
                return $institution;
            }
        }

        $institution = Institution::firstOrFail();
        session(['active_institution_id' => $institution->id]);

        return $institution;
    }

    /**
     * Resolve the active academic year for the institution session dynamically.
     */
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

        $current = $institution->academicYears()->where('is_current', true)->first();
        if ($current) {
            session(['active_academic_year_id' => $current->id]);

            return $current;
        }

        $latest = $institution->academicYears()->orderByDesc('start_date')->orderByDesc('id')->first();
        if ($latest) {
            session(['active_academic_year_id' => $latest->id]);

            return $latest;
        }

        $currentCalendarYear = (int) now()->year;
        $default = DB::transaction(function () use ($institution, $currentCalendarYear): AcademicYear {
            $existing = $institution->academicYears()->lockForUpdate()->where('is_current', true)->first();
            if ($existing) {
                return $existing;
            }

            return $institution->academicYears()->create([
                'name' => (string) $currentCalendarYear,
                'start_date' => Carbon::create($currentCalendarYear, 1, 1)->toDateString(),
                'end_date' => Carbon::create($currentCalendarYear, 12, 31)->toDateString(),
                'is_current' => true,
                'status' => 'active',
            ]);
        });

        session(['active_academic_year_id' => $default->id]);

        return $default;
    }
}
