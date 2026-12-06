<?php

namespace App\Services;

use App\Models\AuditLog;

/**
 * Layanan pencatatan log audit aktivitas sistem ke tabel `audit_logs`.
 */
final class Audit
{
    /**
     * Mencatat satu peristiwa audit beserta aktor, subjek, dan detail perubahannya.
     *
     * @param  array<string, mixed>|null  $changes
     */
    public static function record(string $action, string $subject, ?array $changes = null, ?int $actor = null): void
    {
        AuditLog::create([
            'user_id' => $actor ?? auth()->id(),
            'action' => $action,
            'subject' => $subject,
            'changes' => $changes,
            'created_at' => now(),
        ]);
    }
}
