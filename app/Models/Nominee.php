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

    /**
     * Rules for a `nominees` list: the people being nominated together.
     *
     * @param  mixed  $categoryId  The existing category, or null when it is being created with them.
     * @return array<string, array<int, mixed>>
     */
    public static function listRules(mixed $categoryId = null): array
    {
        return [
            'nominees' => ['array', 'max:'.Category::MAX_NOMINEES],
            'nominees.*.user_id' => [
                'required', 'integer', 'distinct', 'exists:users,id',
                ...($categoryId ? [Rule::unique('nominees', 'user_id')->where('category_id', $categoryId)] : []),
            ],
            'nominees.*.reason' => ['nullable', 'string', 'max:180'],
            'nominees.*.photo_url' => ['nullable', 'string', 'max:300000'],
        ];
    }

    /** @return array<string, string> */
    public static function listMessages(): array
    {
        return [
            'nominees.required' => 'Elige a quién nominar',
            'nominees.max' => 'Máximo cuatro nominados por categoría',
            'nominees.*.user_id.distinct' => 'No repitas a la misma persona',
            'nominees.*.user_id.unique' => 'Esa persona ya está nominada en esta categoría',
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
