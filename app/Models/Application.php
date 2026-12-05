<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Application extends Model
{
    protected $table = 'application';

    protected $primaryKey = 'application_id';

    public function members(): HasMany
    {
        return $this->hasMany(Member::class, 'application_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class, 'application_id');
    }
}
