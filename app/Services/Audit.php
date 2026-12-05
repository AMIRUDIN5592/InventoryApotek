<?php

namespace App\Services;

use App\Models\AuditLog;

final class Audit
{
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
