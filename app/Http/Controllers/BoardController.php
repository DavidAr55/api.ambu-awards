<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\CategorySong;
use App\Models\Ceremony;
use App\Models\Nominee;
use App\Models\Vote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BoardController extends Controller
{
    public function board(Request $request): JsonResponse
    {
        return response()->json($this->loadBoard((bool) $request->user('sanctum')?->isAdmin()));
    }

    public function results(Request $request): JsonResponse
    {
        $isAdmin = (bool) $request->user('sanctum')?->isAdmin();
        // Surprise winners stay secret until the envelopes are opened, even while results are live.
        $board = $this->loadBoard($isAdmin || Ceremony::first()?->revealed === true);
        $ceremony = $board['ceremony'];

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
            $votedWinners = $top > 0 ? $nominees->where('votes', $top)->pluck('name')->values() : collect();
            $surprise = $category['surpriseWinner'] ?? null;
            $winners = $surprise ? collect([$surprise['name']]) : $votedWinners;

            return [
                ...$category,
                'nominees' => $nominees->values(),
                'totalVotes' => $nominees->sum('votes'),
                'winners' => $winners,
                // Who the votes chose, which differs from `winners` when there is a surprise winner.
                'votedWinners' => $votedWinners,
                'tie' => $winners->count() > 1,
            ];
        });

        return response()->json($summary + ['locked' => false, 'categories' => $categories]);
    }

    /** @param  bool  $withSurprises  Whether to tell who the surprise winners are. */
    private function loadBoard(bool $withSurprises = false): array
    {
        $relations = ['nominees', 'song' => fn ($query) => $query->select(CategorySong::SUMMARY)];
        $categories = Category::with($withSurprises ? [...$relations, 'surpriseWinner'] : $relations)
            ->orderBy('order')->orderBy('title')->get()
            ->map(fn (Category $category) => [
                'id' => $category->id,
                'title' => $category->title,
                'emoji' => $category->emoji ?: '🏆',
                'description' => $category->description ?? '',
                'order' => (int) $category->order,
                'nominees' => $category->nominees->map($this->presentNominee(...))->all(),
                'song' => $category->song?->summary(),
                ...($withSurprises ? [
                    'surpriseWinner' => $category->surpriseWinner ? [
                        ...$this->presentNominee($category->surpriseWinner),
                        'on_ballot' => $category->surpriseWinner->on_ballot,
                    ] : null,
                ] : []),
            ])->all();

        return [
            'ceremony' => Ceremony::first(),
            'categories' => $categories,
            'nomineeCount' => Nominee::where('on_ballot', true)->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function presentNominee(Nominee $nominee): array
    {
        return [
            'id' => $nominee->id,
            'user_id' => $nominee->user_id,
            'guest' => $nominee->isGuest(),
            'name' => $nominee->name,
            'reason' => $nominee->reason ?? '',
            'photo_url' => $nominee->photo_url ?? '',
        ];
    }
}
