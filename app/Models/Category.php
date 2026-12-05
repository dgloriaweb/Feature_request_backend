<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $table = 'category';

    protected $primaryKey = 'category_id';

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class, 'category_id');
    }
}
