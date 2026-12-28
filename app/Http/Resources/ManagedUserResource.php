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

        return [
            'user' => [
                'id' => $this->id,
                'name' => $this->name,
                'email' => $this->email,
                'apps' => $memberships->pluck('application_id'),
                'group' => $memberships->pluck('group')->filter()->unique()->implode(', '),
                'memberships' => $memberships,
            ],
            'status' => $this->is_active ? 'Active' : 'Disabled',
            'attempt' => [
                'id' => $this->loginAttempt?->id,
                'failed_attempts' => $this->loginAttempt?->failed_attempts ?? 0,
                'locked_at' => $this->loginAttempt?->locked_at?->toDateTimeString(),
            ],
        ];
    }
}
