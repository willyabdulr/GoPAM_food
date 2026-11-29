<?php

namespace App\Services;

use App\Models\AdminActivityLog;
use App\Models\User;

class AdminActivityLogger
{
    /** @param array<string, mixed> $details */
    public function record(
        User $actor,
        string $action,
        string $description,
        ?string $subjectType = null,
        ?int $subjectId = null,
        array $details = [],
    ): AdminActivityLog {
        return AdminActivityLog::query()->create([
            'actor_id' => $actor->id,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'description' => $description,
            'details' => $details,
            'ip_address' => request()->ip(),
            'created_at' => now(),
        ]);
    }
}
