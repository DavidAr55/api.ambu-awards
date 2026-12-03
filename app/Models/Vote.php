<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['category_id', 'nominee_id', 'user_id', 'voter_name'])]
class Vote extends Model
{
    use HasUuids;
}
