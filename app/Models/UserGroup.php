<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UserGroup extends Model
{
    protected $table = 'user_group';

    protected $primaryKey = 'user_group_id';

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class, 'user_group_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class, 'user_group_id');
    }
}
