<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['category_id', 'user_id', 'name', 'reason', 'photo_url', 'order', 'on_ballot', 'is_surprise_winner'])]
class Nominee extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'on_ballot' => 'boolean',
            'is_surprise_winner' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Nominee $nominee): void {
            if ($nominee->user_id && blank($nominee->name)) {
                $nominee->name = self::defaultName($nominee->user);
            }
        });

        // Nominees cannot vote in their own category, so a vote cast before the nomination is withdrawn.
        // A surprise winner kept off the ballot is still free to vote.
        static::created(function (Nominee $nominee): void {
            if ($nominee->user_id && $nominee->on_ballot !== false) {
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
     * may appear several times in a category, under different ballot names. A guest,
     * someone without an employee number, has no user and is known only by name.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function listRules(): array
    {
        return [
            'nominees' => ['array'],
            ...self::entryRules('nominees.*.'),
        ];
    }

    /**
     * Rules for one person being nominated, its fields starting with `$prefix`.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function entryRules(string $prefix = ''): array
    {
        return [
            "{$prefix}user_id" => ['nullable', 'integer', 'exists:users,id'],
            "{$prefix}name" => ["required_without:{$prefix}user_id", 'nullable', 'string', 'max:60'],
            "{$prefix}reason" => ['nullable', 'string', 'max:180'],
            "{$prefix}photo_url" => ['nullable', 'string', 'max:300000'],
        ];
    }

    /** @return array<string, string> */
    public static function listMessages(): array
    {
        return [
            'nominees.required' => 'Elige a quién nominar',
            'nominees.*.name.required_without' => 'Escribe el nombre del invitado',
            'nominee.name.required_without' => 'Escribe el nombre del invitado',
        ];
    }

    /** Someone from outside the company, with no employee number. */
    public function isGuest(): bool
    {
        return $this->user_id === null;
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
