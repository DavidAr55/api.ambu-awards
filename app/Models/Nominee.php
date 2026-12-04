<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['category_id', 'user_id', 'name', 'reason', 'photo_url', 'order'])]
class Nominee extends Model
{
    use HasUuids;

    protected static function booted(): void
    {
        static::creating(function (Nominee $nominee): void {
            if ($nominee->user_id && blank($nominee->name)) {
                $nominee->name = self::defaultName($nominee->user);
            }
        });

        // Nominees cannot vote in their own category, so a vote cast before the nomination is withdrawn.
        static::created(function (Nominee $nominee): void {
            if ($nominee->user_id) {
                Vote::where('category_id', $nominee->category_id)->where('user_id', $nominee->user_id)->delete();
            }
        });
    }

    /** The name shown on the ballot when no other one is given. */
    public static function defaultName(User $user): string
    {
        return str($user->full_name)->limit(60, '')->toString();
    }

    /**
     * Rules for a `nominees` list: the people being nominated together. The same person
     * may appear several times in a category, under different ballot names.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function listRules(): array
    {
        return [
            'nominees' => ['array'],
            'nominees.*.user_id' => ['required', 'integer', 'exists:users,id'],
            'nominees.*.name' => ['nullable', 'string', 'max:60'],
            'nominees.*.reason' => ['nullable', 'string', 'max:180'],
            'nominees.*.photo_url' => ['nullable', 'string', 'max:300000'],
        ];
    }

    /** @return array<string, string> */
    public static function listMessages(): array
    {
        return [
            'nominees.required' => 'Elige a quién nominar',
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
