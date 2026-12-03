<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Ceremony;
use App\Models\Nominee;
use App\Models\Vote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class VoteController extends Controller
{
    public function mine(Request $request): JsonResponse
    {
        return response()->json(
            Vote::where('user_id', $request->user()->id)->pluck('nominee_id', 'category_id')
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'uuid', 'exists:categories,id'],
            'nominee_id' => ['required', 'uuid'],
        ]);

        if (Ceremony::first()?->voting_open === false) {
            throw ValidationException::withMessages(['category_id' => 'La votación ya está cerrada']);
        }

        if (! Nominee::where('id', $data['nominee_id'])->where('category_id', $data['category_id'])->exists()) {
            throw ValidationException::withMessages(['nominee_id' => 'Ese nominado no pertenece a la categoría']);
        }

        if (Nominee::where('category_id', $data['category_id'])->count() < Category::MIN_NOMINEES) {
            throw ValidationException::withMessages(['category_id' => 'Esta categoría aún no tiene suficientes nominados']);
        }

        $user = $request->user();

        if (Nominee::where('category_id', $data['category_id'])->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages(['category_id' => 'Estás nominado en esta categoría, no puedes votar en ella']);
        }

        Vote::updateOrCreate(
            ['category_id' => $data['category_id'], 'user_id' => $user->id],
            ['nominee_id' => $data['nominee_id'], 'voter_name' => $user->full_name],
        );

        return response()->json($data);
    }

    public function reset(): JsonResponse
    {
        Vote::query()->delete();

        return response()->json(['ok' => true]);
    }
}
