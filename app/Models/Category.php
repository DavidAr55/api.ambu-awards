<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

#[Fillable(['title', 'emoji', 'description', 'order'])]
class Category extends Model
{
    use HasUuids;

    public const MIN_NOMINEES = 2;

    public const MAX_NOMINEES = 4;

    public function nominees(): HasMany
    {
        return $this->hasMany(Nominee::class)->orderBy('order')->orderBy('name');
    }

    /**
     * Appends nominees after the current ones, keeping the total within the limits.
     * Call it inside a transaction.
     *
     * @param  array<int, array{user_id: int, reason?: ?string, photo_url?: ?string}>  $nominees
     * @return Collection<int, Nominee>
     */
    public function addNominees(array $nominees): Collection
    {
        $total = $this->nominees()->count() + count($nominees);

        if ($total < self::MIN_NOMINEES) {
            throw ValidationException::withMessages(['nominees' => 'Una categoría necesita al menos dos nominados']);
        }

        if ($total > self::MAX_NOMINEES) {
            throw ValidationException::withMessages(['nominees' => 'Una categoría admite máximo cuatro nominados']);
        }

        $nextOrder = ($this->nominees()->reorder()->max('order') ?? -1) + 1;

        return collect($nominees)->values()->map(fn (array $nominee, int $index) => $this->nominees()->create([
            'user_id' => $nominee['user_id'],
            'reason' => $nominee['reason'] ?? '',
            'photo_url' => $nominee['photo_url'] ?? '',
            'order' => $nextOrder + $index,
        ]));
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }
}
