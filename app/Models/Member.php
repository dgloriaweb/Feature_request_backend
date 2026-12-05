<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'application_id', 'user_group_id', 'name'])]
class Member extends Model
{
    protected $table = 'member';

    protected $primaryKey = 'member_id';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class, 'application_id');
    }

    public function userGroup(): BelongsTo
    {
        return $this->belongsTo(UserGroup::class, 'user_group_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class, 'member_id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class, 'member_id');
    }

    public function discussions(): HasMany
    {
        return $this->hasMany(Discussion::class, 'member_id');
    }
}
