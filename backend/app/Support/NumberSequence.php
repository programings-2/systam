<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class NumberSequence
{
    /**
     * Allocate the next human-readable sequence number inside the current
     * transaction. A PostgreSQL advisory lock prevents duplicate numbers under
     * concurrent requests (e.g. two receptions issuing invoices at once).
     */
    public static function next(string $tenantId, string $prefix, string $table, string $column): string
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["{$tenantId}:{$table}:{$column}"]);

        $latest = DB::table($table)
            ->where('tenant_id', $tenantId)
            ->where($column, 'like', $prefix.'-%')
            ->orderByDesc($column)
            ->value($column);

        $next = 1;
        if ($latest && preg_match('/-(\d+)$/', $latest, $matches)) {
            $next = (int) $matches[1] + 1;
        }

        return sprintf('%s-%06d', $prefix, $next);
    }

    public static function patientRecord(string $tenantId): string
    {
        return self::next($tenantId, 'MR', 'patients', 'medical_record_no');
    }
}
