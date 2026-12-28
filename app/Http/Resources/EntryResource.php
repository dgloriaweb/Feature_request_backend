<?php

namespace App\Http\Resources;

use App\Models\Member;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'entry_id' => $this->entry_id,
            'application_id' => $this->application_id,
            'member_id' => $this->member_id,
            'type' => $this->type,
            'title' => $this->title,
            'description' => $this->description,
            'category_id' => $this->category_id,
            'user_group_id' => $this->user_group_id,
            'status_id' => $this->status_id,
            'teacher_name' => $this->teacher_name,
            'teacher_instrument' => $this->teacher_instrument,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'category' => $this->whenLoaded('category'),
            'status' => $this->whenLoaded('status'),
            'user_group' => $this->whenLoaded('userGroup'),
            'member' => $this->whenLoaded('member', fn (Member $member) => [
                ...$member->attributesToArray(),
                'user' => $member->relationLoaded('user') ? $member->user?->only(['id', 'name']) : null,
            ]),
            'votes' => $this->whenLoaded('votes'),
            'discussions' => $this->whenLoaded('discussions'),
        ];
    }
}
