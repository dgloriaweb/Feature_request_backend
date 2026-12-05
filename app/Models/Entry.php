<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'member_id',
    'application_id',
    'type',
    'title',
    'description',
    'category_id',
    'user_group_id',
    'status_id',
    'teacher_name',
    'teacher_instrument',
])]
class Entry extends Model
{
    protected $table = 'entry';

    protected $primaryKey = 'entry_id';

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class, 'status_id');
    }

    public function userGroup(): BelongsTo
    {
        return $this->belongsTo(UserGroup::class, 'user_group_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class, 'application_id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class, 'entry_id');
    }

    public function discussions(): HasMany
    {
        return $this->hasMany(Discussion::class, 'entry_id');
    }
}
