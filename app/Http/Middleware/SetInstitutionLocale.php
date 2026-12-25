<?php

namespace App\Http\Middleware;

use App\Http\Controllers\InstitutionLocaleController;
use App\Models\Institution;
use App\Support\InstitutionTranslator;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetInstitutionLocale
{
    /**
     * Set the institution panel locale from session, user, or institution preference (defaulting to Bangla)
     * and enforce pure Bangla or pure English output on rendered HTML responses.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->session()->get('institution_locale');

        if (! is_string($locale) || ! in_array($locale, InstitutionLocaleController::SUPPORTED_LOCALES, true)) {
            $user = $request->user();
            $locale = $user?->preferred_locale;

            if (! is_string($locale) || ! in_array($locale, InstitutionLocaleController::SUPPORTED_LOCALES, true)) {
                $institutionId = $request->session()->get('active_institution_id') ?? $user?->institution_id;
                $locale = $institutionId
                    ? Institution::where('id', $institutionId)->value('preferred_locale')
                    : null;
            }
        }

        if (! is_string($locale) || ! in_array($locale, InstitutionLocaleController::SUPPORTED_LOCALES, true)) {
            $locale = 'bn';
        }

        App::setLocale($locale);
        Carbon::setLocale($locale);
        view()->share('institutionLocale', $locale);

        $response = $next($request);

        if ($this->shouldTranslateResponse($response)) {
            $content = $response->getContent();

            if (is_string($content) && $content !== '') {
                $response->setContent(InstitutionTranslator::translateHtml($content, $locale));
            }
        }

        return $response;
    }

    /**
     * Determine whether the HTTP response contains translatable HTML content.
     */
    private function shouldTranslateResponse(Response $response): bool
    {
        if ($response->isRedirection()) {
            return false;
        }

        $contentType = (string) $response->headers->get('Content-Type', '');

        return $contentType === '' || str_contains(strtolower($contentType), 'text/html');
    }
}
