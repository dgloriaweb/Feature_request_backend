<?php

namespace App\Http\Resources;

use App\Models\Member;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ManagedUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $memberships = $this->members->map(fn (Member $member) => [
            'member_id' => $member->member_id,
            'application_id' => $member->application_id,
            'user_group_id' => $member->user_group_id,
            'group' => $member->userGroup?->code,
        ]);

        $accountStatus = match (true) {
            ! $this->is_active => 'Disabled',
            $this->loginAttempt?->locked_at !== null => 'Locked',
            default => 'Enabled',
        };

        return [
            'user' => [
                'id' => $this->id,
                'name' => $this->name,
                'email' => $this->email,
                'apps' => $memberships->pluck('application_id')->unique()->values(),
                'group' => $memberships->pluck('group')->filter()->unique()->implode(', '),
                'memberships' => $memberships,
            ],
            'account_status' => $accountStatus,
            'status' => $accountStatus === 'Enabled' ? 'Active' : $accountStatus,
            'attempt' => [
                'id' => $this->loginAttempt?->locked_at ? $this->loginAttempt->lockout_id : null,
                'failed_attempts' => $this->loginAttempt?->failed_attempts ?? 0,
                'locked_at' => $this->loginAttempt?->locked_at?->toDateTimeString(),
            ],
        ];
    }
}
