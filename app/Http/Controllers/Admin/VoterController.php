<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Nominee;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Http\JsonResponse;

class VoterController extends Controller
{
    /**
     * Who has voted and how far along they are. The ballot stays secret: only counts, never choices.
     * A person's ballot is every category open to voting minus the ones they are nominated in.
     */
    public function index(): JsonResponse
    {
        $open = Category::withCount(['nominees as ballot_count' => fn ($query) => $query->where('on_ballot', true)])
            ->get(['id'])
            ->filter(fn (Category $category) => $category->ballot_count >= Category::MIN_NOMINEES)
            ->pluck('id');

        $nominatedIn = Nominee::where('on_ballot', true)->whereNotNull('user_id')->whereIn('category_id', $open)
            ->get(['user_id', 'category_id'])
            ->groupBy('user_id')
            ->map(fn ($nominees) => $nominees->pluck('category_id')->all());

        $votes = Vote::whereNotNull('user_id')->whereIn('category_id', $open)
            ->get(['user_id', 'category_id', 'updated_at'])
            ->groupBy('user_id');

        $voters = User::orderBy('full_name')->get(['id', 'full_name', 'role'])->map(function (User $user) use ($open, $nominatedIn, $votes) {
            $ballot = $open->diff($nominatedIn[$user->id] ?? []);
            $cast = ($votes[$user->id] ?? collect())->whereIn('category_id', $ballot);

            return [
                'id' => $user->id,
                'name' => $user->full_name,
                'role' => $user->role,
                'votes' => $cast->count(),
                'ballot' => $ballot->count(),
                'lastVoteAt' => $cast->max('updated_at')?->toIso8601String(),
            ];
        });

        return response()->json(['voters' => $voters->values()]);
    }
}
