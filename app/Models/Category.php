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

    public function nominees(): HasMany
    {
        return $this->hasMany(Nominee::class)->orderBy('order')->orderBy('name');
    }

    /**
     * Appends nominees after the current ones, keeping the total at the minimum or above.
     * Call it inside a transaction.
     *
     * @param  array<int, array{user_id: int, name?: ?string, reason?: ?string, photo_url?: ?string}>  $nominees
     * @return Collection<int, Nominee>
     */
    public function addNominees(array $nominees): Collection
    {
        $total = $this->nominees()->count() + count($nominees);

        if ($total < self::MIN_NOMINEES) {
            throw ValidationException::withMessages(['nominees' => 'Una categoría necesita al menos dos nominados']);
        }

        $users = User::findMany(array_column($nominees, 'user_id'))->keyBy('id');
        $nominees = array_map(fn (array $nominee) => [
            ...$nominee,
            'name' => filled($nominee['name'] ?? null) ? $nominee['name'] : Nominee::defaultName($users[$nominee['user_id']]),
        ], array_values($nominees));

        $this->ensureDistinctNames(array_column($nominees, 'name'));

        $nextOrder = ($this->nominees()->reorder()->max('order') ?? -1) + 1;

        return collect($nominees)->values()->map(fn (array $nominee, int $index) => $this->nominees()->create([
            'user_id' => $nominee['user_id'],
            'name' => $nominee['name'],
            'reason' => $nominee['reason'] ?? '',
            'photo_url' => $nominee['photo_url'] ?? '',
            'order' => $nextOrder + $index,
        ]));
    }

    /**
     * Two entries with the same name cannot be told apart on the ballot.
     *
     * @param  array<int, string>  $names  Names about to be added.
     */
    public function ensureDistinctNames(array $names, ?string $exceptNomineeId = null): void
    {
        $taken = $this->nominees()->when($exceptNomineeId, fn ($query) => $query->whereKeyNot($exceptNomineeId))->pluck('name');

        $repeated = $taken->concat($names)->map(fn (string $name) => mb_strtolower(trim($name)))->duplicates();

        if ($repeated->isNotEmpty()) {
            throw ValidationException::withMessages(['nominees' => 'Ya hay un nominado con ese nombre en la categoría: usa otro nombre en la boleta']);
        }
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }
}
