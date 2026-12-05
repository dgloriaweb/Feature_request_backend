<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Status extends Model
{
    protected $table = 'status';

    protected $primaryKey = 'status_id';

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class, 'status_id');
    }
}
