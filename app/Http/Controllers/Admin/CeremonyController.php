<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ceremony;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CeremonyController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:60'],
            'tagline' => ['nullable', 'string', 'max:140'],
            'venue' => ['nullable', 'string', 'max:80'],
            'event_date' => ['nullable', 'date'],
            'voting_open' => ['required', 'boolean'],
            'revealed' => ['required', 'boolean'],
            'results_mode' => ['required', 'in:sealed,count_only,live'],
        ]);

        $data['tagline'] ??= '';
        $data['venue'] ??= '';

        $ceremony = Ceremony::first() ?? new Ceremony;
        $ceremony->fill($data)->save();

        return response()->json($ceremony);
    }
}
