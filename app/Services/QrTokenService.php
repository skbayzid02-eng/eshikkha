<?php

namespace App\Services;

use App\Models\Student;

class QrTokenService
{
    public const PREFIX = 'EQ1';

    public const TTL_SECONDS = 300; // 5 minutes rotating validity

    /**
     * Generate a compact HMAC-SHA256 signed QR payload for a student.
     * Format: EQ1:{student_id}:{institution_id}:{exp_unix}:{sig16}
     *
     * @return array{token: string, expires_at: int, expires_in_seconds: int}
     */
    public function generateForStudent(Student $student, ?int $ttlSeconds = null): array
    {
        $ttl = $ttlSeconds ?? self::TTL_SECONDS;
        $expUnix = now()->addSeconds($ttl)->timestamp;
        $base = self::PREFIX.":{$student->id}:{$student->institution_id}:{$expUnix}";
        $sig = $this->sign($base);

        return [
            'token' => "{$base}:{$sig}",
            'expires_at' => $expUnix,
            'expires_in_seconds' => $ttl,
        ];
    }

    /**
     * Detect whether a scanned string uses the signed eShikkha QR format (including tampered EQ* prefixes).
     */
    public function isSignedToken(string $qrData): bool
    {
        return preg_match('/^EQ\d+:/i', trim($qrData)) === 1;
    }

    /**
     * Verify a signed QR token for cryptographic integrity, expiration, and institution ownership.
     *
     * @return array{valid: bool, student_id?: int, institution_id?: int, error_code?: string, message?: string}
     */
    public function verifySignedToken(string $qrData, int $expectedInstitutionId): array
    {
        $trimmed = trim($qrData);
        $parts = explode(':', $trimmed);

        if (count($parts) !== 5 || $parts[0] !== self::PREFIX) {
            return [
                'valid' => false,
                'error_code' => 'forged',
                'message' => 'অবৈধ বা জালিয়াতি করা QR কোড শনাক্ত হয়েছে!',
            ];
        }

        [, $studentIdRaw, $institutionIdRaw, $expRaw, $providedSig] = $parts;

        if (
            ! ctype_digit($studentIdRaw)
            || ! ctype_digit($institutionIdRaw)
            || ! ctype_digit($expRaw)
            || preg_match('/^[0-9a-f]{16}$/', $providedSig) !== 1
        ) {
            return [
                'valid' => false,
                'error_code' => 'forged',
                'message' => 'অবৈধ বা জালিয়াতি করা QR কোড শনাক্ত হয়েছে!',
            ];
        }

        $base = "{$parts[0]}:{$studentIdRaw}:{$institutionIdRaw}:{$expRaw}";
        $expectedSig = $this->sign($base);

        if (! hash_equals($expectedSig, $providedSig)) {
            return [
                'valid' => false,
                'error_code' => 'forged',
                'message' => 'QR কোডের নিরাপত্তা স্বাক্ষর (Signature) মেলেনি! জালিয়াতির চেষ্টা প্রতিরোধ করা হয়েছে।',
            ];
        }

        $expUnix = (int) $expRaw;
        if (now()->timestamp > $expUnix) {
            return [
                'valid' => false,
                'error_code' => 'expired',
                'message' => 'এই QR কোডের মেয়াদ শেষ হয়ে গেছে। শিক্ষার্থীর অ্যাপ থেকে নতুন QR কোড দেখান।',
            ];
        }

        $institutionId = (int) $institutionIdRaw;
        if ($institutionId !== $expectedInstitutionId) {
            return [
                'valid' => false,
                'error_code' => 'wrong_institution',
                'message' => 'এই QR কোডটি আপনার প্রতিষ্ঠানের শিক্ষার্থীর নয়।',
            ];
        }

        return [
            'valid' => true,
            'student_id' => (int) $studentIdRaw,
            'institution_id' => $institutionId,
        ];
    }

    protected function sign(string $payload): string
    {
        $secret = (string) config('app.key');

        return substr(hash_hmac('sha256', $payload, $secret), 0, 16);
    }
}
