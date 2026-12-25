<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;

class InstitutionLocaleController extends Controller
{
    /**
     * Supported locales for the institution management panel.
     *
     * @var list<string>
     */
    public const SUPPORTED_LOCALES = ['bn', 'en'];

    /**
     * Switch the active language for the institution panel, persist to DB, and redirect back.
     */
    public function switch(Request $request, string $locale): RedirectResponse
    {
        if (! in_array($locale, self::SUPPORTED_LOCALES, true)) {
            abort(404);
        }

        $request->session()->put('institution_locale', $locale);
        App::setLocale($locale);

        $user = $request->user();
        if ($user) {
            $user->forceFill(['preferred_locale' => $locale])->save();

            $institutionId = $request->session()->get('active_institution_id') ?? $user->institution_id;
            if ($institutionId && in_array($user->role, ['institution_admin', 'super_admin'], true)) {
                Institution::where('id', $institutionId)->update(['preferred_locale' => $locale]);
            }
        }

        $fallback = $request->routeIs('manage.locale.switch')
            ? route('manage.login')
            : route('institution.dashboard');

        return redirect()->back(fallback: $fallback);
    }
}
