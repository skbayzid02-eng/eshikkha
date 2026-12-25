<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class InstitutionSequenceService
{
    /**
     * Atomically generate the next sequence number for an institution and key.
     * Prevents race-condition duplicates compared to count() + 1.
     */
    public static function nextNumber(int $institutionId, string $sequenceKey, int $minBaseline = 0): int
    {
        return DB::transaction(function () use ($institutionId, $sequenceKey, $minBaseline): int {
            $row = DB::table('institution_sequences')
                ->where('institution_id', $institutionId)
                ->where('sequence_key', $sequenceKey)
                ->lockForUpdate()
                ->first();

            $now = now();

            if (! $row) {
                $next = max(1, $minBaseline + 1);
                DB::table('institution_sequences')->insert([
                    'institution_id' => $institutionId,
                    'sequence_key' => $sequenceKey,
                    'last_number' => $next,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                return $next;
            }

            $next = max((int) $row->last_number + 1, $minBaseline + 1);

            DB::table('institution_sequences')
                ->where('id', $row->id)
                ->update([
                    'last_number' => $next,
                    'updated_at' => $now,
                ]);

            return $next;
        });
    }
}
