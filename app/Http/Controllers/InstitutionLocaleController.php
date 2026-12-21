<?php

namespace App\Http\Controllers;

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
     * Switch the active language for the institution panel and redirect back.
     */
    public function switch(Request $request, string $locale): RedirectResponse
    {
        if (! in_array($locale, self::SUPPORTED_LOCALES, true)) {
            abort(404);
        }

        $request->session()->put('institution_locale', $locale);
        App::setLocale($locale);

        $fallback = $request->routeIs('manage.locale.switch')
            ? route('manage.login')
            : route('institution.dashboard');

        return redirect()->back(fallback: $fallback);
    }
}
