<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['category_id', 'name', 'reason', 'photo_url', 'order'])]
class Nominee extends Model
{
    use HasUuids;

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
