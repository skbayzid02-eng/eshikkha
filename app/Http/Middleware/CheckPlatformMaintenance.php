<?php

namespace App\Http\Middleware;

use App\Models\PlatformSetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPlatformMaintenance
{
    /**
     * Block public & portal requests with HTTP 503 when Platform Maintenance Mode is enabled,
     * while always keeping Super Admin routes, health checks, and app-config endpoints accessible.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (
            $request->is('super-admin')
            || $request->is('super-admin/*')
            || $request->is('up')
            || $request->is('api/health')
            || $request->is('api/app-config/*')
        ) {
            return $next($request);
        }

        $setting = PlatformSetting::currentIfReady();

        if (! $setting || ! $setting->maintenance_mode) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'success' => false,
                'maintenance_mode' => true,
                'title' => $setting->maintenance_title,
                'message' => $setting->maintenance_message ?: 'সিস্টেম রক্ষণাবেক্ষণ চলছে। কিছুক্ষণ পর আবার চেষ্টা করুন।',
                'ends_at' => $setting->maintenance_ends_at?->toIso8601String(),
                'support_phone' => $setting->support_phone,
                'support_email' => $setting->support_email,
            ], 503);
        }

        return response()->view('errors.maintenance', [
            'setting' => $setting,
        ], 503);
    }
}
