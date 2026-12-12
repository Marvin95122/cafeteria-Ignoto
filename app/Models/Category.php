<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use UsesUtcTimestamps;

    protected $fillable = ['name', 'active'];

    public function products()
    {
        return $this->hasMany(Product::class);
    }
}