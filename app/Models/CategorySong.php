<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The clip of a song that plays while people vote in a category and when its envelope is opened. */
#[Fillable(['title', 'duration', 'audio'])]
class CategorySong extends Model
{
    use HasUuids;

    /** Columns for listings: everything but the audio itself. */
    public const SUMMARY = ['id', 'category_id', 'title', 'duration'];

    protected function casts(): array
    {
        return [
            'duration' => 'float',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * What the board shows: enough to name the clip and fetch it. Every upload is a new record, so the
     * id doubles as a version and the audio can be cached for good.
     *
     * @return array{title: string, duration: float, version: string}
     */
    public function summary(): array
    {
        return [
            'title' => $this->title,
            'duration' => $this->duration,
            'version' => $this->id,
        ];
    }
}
