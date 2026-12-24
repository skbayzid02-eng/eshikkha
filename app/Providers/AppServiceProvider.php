<?php

namespace App\Providers;

use App\Models\Institution;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (config('app.force_https')) {
            URL::forceScheme('https');
        }

        // Share active & all Academic Years across EVERY page in the Institution Admin Panel
        View::composer(['layouts.institution', 'institution.*'], function (\Illuminate\View\View $view): void {
            $data = $view->getData();
            $institution = $data['institution'] ?? null;

            if (! $institution instanceof Institution) {
                $user = Auth::user();
                $institutionId = session('active_institution_id') ?: $user?->institution_id;
                if ($institutionId) {
                    $institution = Institution::find($institutionId);
                }
            }

            if (! $institution instanceof Institution) {
                return;
            }

            $allYears = $data['allAcademicYears']
                ?? $institution->academicYears()->orderBy('name', 'desc')->get();

            if ($allYears->isEmpty()) {
                $defaultYear = $institution->academicYears()->create([
                    'name' => '2026',
                    'start_date' => '2026-01-01',
                    'end_date' => '2026-12-31',
                    'is_current' => true,
                    'status' => 'active',
                ]);
                $allYears = collect([$defaultYear]);
            }

            $activeYear = $data['activeYear'] ?? null;
            if (! $activeYear) {
                $sessionYearId = session('active_academic_year_id');
                if ($sessionYearId) {
                    $activeYear = $allYears->firstWhere('id', (int) $sessionYearId);
                }
                if (! $activeYear) {
                    $activeYear = $allYears->firstWhere('is_current', true) ?? $allYears->first();
                }
            }

            $view->with([
                'layoutAcademicYears' => $allYears,
                'layoutActiveYear' => $activeYear,
            ]);

            if (! array_key_exists('activeYear', $data)) {
                $view->with('activeYear', $activeYear);
            }
            if (! array_key_exists('allAcademicYears', $data)) {
                $view->with('allAcademicYears', $allYears);
            }
        });

        // Brute-force protection for Web & API login endpoints (5 attempts/min per account + IP)
        RateLimiter::for('auth-login', function (Request $request) {
            $identifier = Str::transliterate(
                Str::lower((string) ($request->input('email') ?? $request->input('identifier') ?? 'guest'))
            );

            return Limit::perMinute(5)->by($identifier.'|'.$request->ip())->response(function (Request $req, array $headers) {
                if ($req->is('api/*') || $req->expectsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'অতিরিক্ত লগইন চেষ্টা করা হয়েছে। অনুগ্রহ করে ১ মিনিট পর আবার চেষ্টা করুন।',
                    ], 429, $headers);
                }

                return response('অতিরিক্ত লগইন চেষ্টা করা হয়েছে। অনুগ্রহ করে ১ মিনিট পর আবার চেষ্টা করুন।', 429, $headers);
            });
        });

        // Spam & abuse protection for registration endpoints (5 attempts/min per IP)
        RateLimiter::for('auth-register', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip())->response(function (Request $req, array $headers) {
                if ($req->is('api/*') || $req->expectsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'অতিরিক্ত নিবন্ধন অনুরোধ পাঠানো হয়েছে। কিছুক্ষণ পর আবার চেষ্টা করুন।',
                    ], 429, $headers);
                }

                return response('অতিরিক্ত নিবন্ধন অনুরোধ পাঠানো হয়েছে। কিছুক্ষণ পর আবার চেষ্টা করুন।', 429, $headers);
            });
        });

        // Admin panel rate limiter (Super Admin & Institution Admin panels)
        RateLimiter::for('admin-panel', function (Request $request) {
            $key = ($request->user()?->id ?? 'guest').'|'.$request->ip();

            return Limit::perMinute(120)->by($key)->response(function (Request $req, array $headers) {
                if ($req->expectsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'অ্যাডমিন প্যানেলে অতিরিক্ত অনুরোধ পাঠানো হয়েছে। কিছুক্ষণ পর আবার চেষ্টা করুন।',
                    ], 429, $headers);
                }

                return response('অতিরিক্ত অনুরোধ পাঠানো হয়েছে। কিছুক্ষণ পর আবার চেষ্টা করুন।', 429, $headers);
            });
        });

        // Authenticated API general rate limiter
        RateLimiter::for('api', function (Request $request) {
            $key = ($request->user()?->id ?? 'guest').'|'.$request->ip();

            return Limit::perMinute(120)->by($key)->response(function (Request $req, array $headers) {
                return response()->json([
                    'success' => false,
                    'message' => 'অতিরিক্ত API অনুরোধ পাঠানো হয়েছে। অনুগ্রহ করে কিছুক্ষণ পর আবার চেষ্টা করুন।',
                ], 429, $headers);
            });
        });

        // Public API catalog & health endpoints rate limiter
        RateLimiter::for('api-public', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip())->response(function (Request $req, array $headers) {
                return response()->json([
                    'success' => false,
                    'message' => 'অতিরিক্ত অনুরোধ পাঠানো হয়েছে। অনুগ্রহ করে কিছুক্ষণ পর আবার চেষ্টা করুন।',
                ], 429, $headers);
            });
        });

        // QR Attendance scan rate limiter (Teacher & Admin QR scanner)
        RateLimiter::for('qr-scan', function (Request $request) {
            $key = ($request->user()?->id ?? 'guest').'|'.$request->ip();

            return Limit::perMinute(30)->by($key)->response(function (Request $req, array $headers) {
                return response()->json([
                    'success' => false,
                    'message' => 'অতিরিক্ত QR স্ক্যান অনুরোধ পাঠানো হয়েছে। অনুগ্রহ করে ১ মিনিট পর আবার চেষ্টা করুন।',
                ], 429, $headers);
            });
        });

        // Student QR token generation rate limiter
        RateLimiter::for('qr-token', function (Request $request) {
            $key = ($request->user()?->id ?? 'guest').'|'.$request->ip();

            return Limit::perMinute(20)->by($key)->response(function (Request $req, array $headers) {
                return response()->json([
                    'success' => false,
                    'message' => 'অতিরিক্ত QR কোড রিকোয়েস্ট পাঠানো হয়েছে। কিছুক্ষণ পর আবার চেষ্টা করুন।',
                ], 429, $headers);
            });
        });

        // Lightweight student live QR attendance status polling rate limiter
        RateLimiter::for('qr-status', function (Request $request) {
            $key = ($request->user()?->id ?? 'guest').'|'.$request->ip();

            return Limit::perMinute(60)->by($key)->response(function (Request $req, array $headers) {
                return response()->json([
                    'success' => false,
                    'message' => 'অতিরিক্ত হাজিরা স্ট্যাটাস অনুরোধ পাঠানো হয়েছে। কিছুক্ষণ পর আবার চেষ্টা করুন।',
                ], 429, $headers);
            });
        });
    }
}
