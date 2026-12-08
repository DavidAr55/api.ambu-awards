<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Ceremony;
use App\Models\Nominee;
use App\Models\Vote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BoardController extends Controller
{
    public function board(): JsonResponse
    {
        return response()->json($this->loadBoard());
    }

    public function results(Request $request): JsonResponse
    {
        $board = $this->loadBoard();
        $ceremony = $board['ceremony'];
        $isAdmin = (bool) $request->user('sanctum')?->isAdmin();

        $mode = $ceremony?->results_mode ?? 'sealed';
        $unlocked = $isAdmin || $ceremony?->revealed === true || $mode === 'live';

        $summary = [
            'isAdmin' => $isAdmin,
            'mode' => $mode,
            'revealed' => (bool) $ceremony?->revealed,
            'eventDate' => $ceremony?->event_date,
            'title' => $ceremony?->title ?? 'Los Felix Awords 2026',
            'totalVotes' => Vote::count(),
            'voters' => Vote::distinct('user_id')->count('user_id'),
        ];

        if (! $unlocked) {
            return response()->json($summary + ['locked' => true, 'categories' => []]);
        }

        $tally = Vote::selectRaw('nominee_id, count(*) as total')->groupBy('nominee_id')->pluck('total', 'nominee_id');

        $categories = collect($board['categories'])->map(function (array $category) use ($tally) {
            $nominees = collect($category['nominees'])
                ->map(fn (array $nominee) => [...$nominee, 'votes' => (int) ($tally[$nominee['id']] ?? 0)]);
            $top = $nominees->max('votes') ?? 0;
            $winners = $top > 0 ? $nominees->where('votes', $top)->pluck('name')->values() : collect();

            return [
                ...$category,
                'nominees' => $nominees->values(),
                'totalVotes' => $nominees->sum('votes'),
                'winners' => $winners,
                'tie' => $winners->count() > 1,
            ];
        });

        return response()->json($summary + ['locked' => false, 'categories' => $categories]);
    }

    private function loadBoard(): array
    {
        $categories = Category::with('nominees')->orderBy('order')->orderBy('title')->get()
            ->map(fn (Category $category) => [
                'id' => $category->id,
                'title' => $category->title,
                'emoji' => $category->emoji ?: '🏆',
                'description' => $category->description ?? '',
                'order' => (int) $category->order,
                'nominees' => $category->nominees->map(fn (Nominee $nominee) => [
                    'id' => $nominee->id,
                    'user_id' => $nominee->user_id,
                    'name' => $nominee->name,
                    'reason' => $nominee->reason ?? '',
                    'photo_url' => $nominee->photo_url ?? '',
                ])->all(),
            ])->all();

        return [
            'ceremony' => Ceremony::first(),
            'categories' => $categories,
            'nomineeCount' => Nominee::count(),
        ];
    }
}
