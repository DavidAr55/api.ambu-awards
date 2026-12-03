<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\Rule;

#[Fillable(['category_id', 'user_id', 'name', 'reason', 'photo_url', 'order'])]
class Nominee extends Model
{
    use HasUuids;

    protected static function booted(): void
    {
        static::creating(function (Nominee $nominee): void {
            if ($nominee->user_id) {
                $nominee->name = str($nominee->user->full_name)->limit(60, '')->toString();
            }
        });

        // Nominees cannot vote in their own category, so a vote cast before the nomination is withdrawn.
        static::created(function (Nominee $nominee): void {
            if ($nominee->user_id) {
                Vote::where('category_id', $nominee->category_id)->where('user_id', $nominee->user_id)->delete();
            }
        });
    }

    /** @return array<int, mixed> Rules for the user being nominated in a category. */
    public static function userRules(mixed $categoryId): array
    {
        return [
            'required', 'integer', 'exists:users,id',
            Rule::unique('nominees', 'user_id')->where('category_id', $categoryId),
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
