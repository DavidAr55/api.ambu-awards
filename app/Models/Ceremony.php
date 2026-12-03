<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['title', 'tagline', 'venue', 'event_date', 'voting_open', 'revealed', 'results_mode'])]
class Ceremony extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'event_date' => 'datetime',
            'voting_open' => 'boolean',
            'revealed' => 'boolean',
        ];
    }
}
