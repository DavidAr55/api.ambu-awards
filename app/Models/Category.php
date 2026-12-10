<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

#[Fillable(['title', 'emoji', 'description', 'order'])]
class Category extends Model
{
    use HasUuids;

    public const MIN_NOMINEES = 2;

    /** The nominees on the ballot, the ones people vote for. */
    public function nominees(): HasMany
    {
        return $this->hasMany(Nominee::class)->where('on_ballot', true)->orderBy('order')->orderBy('name');
    }

    /** Wins the category whatever the votes say: a nominee on the ballot, or someone kept off it. */
    public function surpriseWinner(): HasOne
    {
        return $this->hasOne(Nominee::class)->where('is_surprise_winner', true);
    }

    /** The clip that plays in this category, if it has one. */
    public function song(): HasOne
    {
        return $this->hasOne(CategorySong::class);
    }

    /**
     * Appends nominees after the current ones, keeping the total at the minimum or above.
     * Call it inside a transaction.
     *
     * @param  array<int, array{user_id?: ?int, name?: ?string, reason?: ?string, photo_url?: ?string}>  $nominees
     * @return Collection<int, Nominee>
     */
    public function addNominees(array $nominees): Collection
    {
        $total = $this->nominees()->count() + count($nominees);

        if ($total < self::MIN_NOMINEES) {
            throw ValidationException::withMessages(['nominees' => 'Una categoría necesita al menos dos nominados']);
        }

        $nominees = self::withNames($nominees);

        $this->ensureDistinctNames(array_column($nominees, 'name'));

        $nextOrder = ($this->nominees()->reorder()->max('order') ?? -1) + 1;

        return collect($nominees)->values()->map(fn (array $nominee, int $index) => $this->nominees()->create([
            ...self::nomineeFields($nominee),
            'order' => $nextOrder + $index,
        ]));
    }

    /**
     * Makes a nominee the surprise winner, or clears it with null. The winner is either
     * a ballot nominee (`nominee_id`) or someone off the ballot (`nominee`), who only
     * exists as the winner and is removed when the winner changes. Call it inside a transaction.
     *
     * @param  array{nominee_id?: ?string, nominee?: ?array{user_id?: ?int, name?: ?string, reason?: ?string, photo_url?: ?string}}|null  $winner
     */
    public function setSurpriseWinner(?array $winner): ?Nominee
    {
        $this->hasMany(Nominee::class)->where('on_ballot', false)->delete();
        $this->hasMany(Nominee::class)->update(['is_surprise_winner' => false]);

        if (filled($winner['nominee_id'] ?? null)) {
            $nominee = $this->nominees()->find($winner['nominee_id'])
                ?? throw ValidationException::withMessages(['nominee_id' => 'Ese nominado no pertenece a la categoría']);
            $nominee->update(['is_surprise_winner' => true]);

            return $nominee;
        }

        if (filled($winner['nominee'] ?? null)) {
            [$nominee] = self::withNames([$winner['nominee']]);

            return $this->hasMany(Nominee::class)->create([
                ...self::nomineeFields($nominee),
                'on_ballot' => false,
                'is_surprise_winner' => true,
            ]);
        }

        return null;
    }

    /**
     * Fills in the ballot name of each entry: a person's own unless another is given.
     * Guests have no user, so their name is always given.
     *
     * @param  array<int, array<string, mixed>>  $nominees
     * @return array<int, array<string, mixed>>
     */
    private static function withNames(array $nominees): array
    {
        // Validated lists can come back out of order when only some entries have a user.
        ksort($nominees);
        $users = User::findMany(array_filter(array_column($nominees, 'user_id')))->keyBy('id');

        return array_map(fn (array $nominee) => [
            ...$nominee,
            'name' => filled($nominee['name'] ?? null) ? $nominee['name'] : Nominee::defaultName($users[$nominee['user_id']]),
        ], array_values($nominees));
    }

    /**
     * @param  array<string, mixed>  $nominee
     * @return array<string, mixed>
     */
    private static function nomineeFields(array $nominee): array
    {
        return [
            'user_id' => $nominee['user_id'] ?? null,
            'name' => $nominee['name'],
            'reason' => $nominee['reason'] ?? '',
            'photo_url' => $nominee['photo_url'] ?? '',
        ];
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
