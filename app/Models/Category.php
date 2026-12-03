<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['title', 'emoji', 'description', 'order'])]
class Category extends Model
{
    use HasUuids;

    public function nominees(): HasMany
    {
        return $this->hasMany(Nominee::class)->orderBy('order')->orderBy('name');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }
}
