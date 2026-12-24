<?php

namespace App\Http\Middleware;

use App\Services\ActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockMaliciousPayloads
{
    /**
     * Fields that legitimately contain raw passwords, encoded binary payloads, or structured JSON.
     *
     * @var list<string>
     */
    private const SKIP_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'new_password',
        'attachments_base64',
        'grid_json',
        'routine_json',
        'operations',
    ];

    /**
     * Regex patterns detecting XSS, script injection, phishing URI schemes, and embedded active content.
     *
     * @var list<string>
     */
    private const DANGEROUS_PATTERNS = [
        '/<\s*script\b/i',
        '/<\s*\/\s*script\s*>/i',
        '/<\s*iframe\b/i',
        '/<\s*object\b/i',
        '/<\s*embed\b/i',
        '/\bjavascript\s*:/i',
        '/\bvbscript\s*:/i',
        '/data\s*:\s*text\/html/i',
        '/<\s*[a-z][^>]*\bon(?:error|load|click|mouseover|focus|submit|input)\s*=/i',
    ];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $offendingField = $this->findMaliciousField($request->all());

        if ($offendingField !== null) {
            ActivityLogger::record(
                'security',
                'security.malicious_payload_blocked',
                "সন্দেহজনক কোড বা ক্ষতিকর লিংক ইনজেকশন প্রচেষ্টা ({$offendingField}) ব্লক করা হয়েছে।",
                null,
                $request->user()?->institution_id,
                [
                    'field' => $offendingField,
                    'path' => $request->path(),
                    'method' => $request->method(),
                    'ip' => $request->ip(),
                ],
                'danger',
                $request->user()
            );

            $message = 'নিরাপত্তার স্বার্থে সন্দেহজনক স্ক্রিপ্ট, কোড বা অনিরাপদ লিংক গ্রহণ করা হয়নি।';

            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $message,
                    'field' => $offendingField,
                ], 422);
            }

            return back()->withInput()->with('error', $message);
        }

        return $next($request);
    }

    /**
     * @param  array<string|int, mixed>  $data
     */
    private function findMaliciousField(array $data, string $prefix = ''): ?string
    {
        foreach ($data as $key => $value) {
            $keyStr = (string) $key;
            if (in_array($keyStr, self::SKIP_KEYS, true)) {
                continue;
            }

            $fullKey = $prefix === '' ? $keyStr : "{$prefix}.{$keyStr}";

            if (is_array($value)) {
                $nested = $this->findMaliciousField($value, $fullKey);
                if ($nested !== null) {
                    return $nested;
                }
            } elseif (is_string($value) && $value !== '') {
                foreach (self::DANGEROUS_PATTERNS as $pattern) {
                    if (preg_match($pattern, $value) === 1) {
                        return $fullKey;
                    }
                }
            }
        }

        return null;
    }
}
