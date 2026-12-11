<?php

declare(strict_types=1);

namespace App\Services\Escrow;

use App\Models\Escrow\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Every important action writes an audit record. Audit logs are
 * append-only and never deleted.
 */
class AuditLogger
{
    public function log(
        string $action,
        ?Model $auditable = null,
        ?array $before = null,
        ?array $after = null,
        ?string $reason = null,
        ?User $actor = null,
    ): AuditLog {
        return AuditLog::query()->create([
            'user_id' => $actor?->id ?? Auth::id(),
            'action' => $action,
            'auditable_type' => $auditable !== null ? $auditable->getMorphClass() : null,
            'auditable_id' => $auditable?->getKey(),
            'before' => $before,
            'after' => $after,
            'ip_address' => request()?->ip(),
            'user_agent' => substr((string) request()?->userAgent(), 0, 255),
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }
}
