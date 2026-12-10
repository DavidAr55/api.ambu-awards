<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\CategorySong;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CategorySongController extends Controller
{
    /** Roughly 1.5 MB of MP3 once decoded: a minute of clip at 192 kbps. */
    private const MAX_AUDIO_LENGTH = 2_000_000;

    private const PREFIX = 'data:audio/mpeg;base64,';

    /** Serves the clip. Its URL carries the version, so browsers can keep it for good. */
    public function show(Category $category): Response
    {
        $song = $category->song()->firstOrFail();

        return response(base64_decode($song->audio), 200, [
            'Content-Type' => 'audio/mpeg',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    /** Sets or replaces the clip. The browser cuts and encodes it, so it arrives as a short MP3. */
    public function update(Request $request, Category $category): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'duration' => ['required', 'numeric', 'min:1', 'max:61'],
            'audio' => ['required', 'string', 'max:'.self::MAX_AUDIO_LENGTH],
        ], [
            'audio.max' => 'El clip es demasiado pesado: elige un tramo más corto',
        ]);

        // Checked by hand: the prefix ends in a comma, which validation rules would read as a separator.
        $base64 = substr($data['audio'], strlen(self::PREFIX));
        if (! str_starts_with($data['audio'], self::PREFIX) || base64_decode($base64, true) === false) {
            throw ValidationException::withMessages(['audio' => 'El clip tiene que ser un MP3']);
        }
        $data['audio'] = $base64;

        // Replaced rather than updated, so every upload gets a new id: the version that busts caches.
        $song = DB::transaction(function () use ($category, $data) {
            $category->song()->delete();

            return $category->song()->create($data);
        });

        return response()->json($song->summary());
    }

    /** Renames the clip without uploading it again. */
    public function rename(Request $request, Category $category): JsonResponse
    {
        $song = $category->song()->select(CategorySong::SUMMARY)->firstOrFail();
        $song->update($request->validate(['title' => ['required', 'string', 'max:120']]));

        return response()->json($song->summary());
    }

    public function destroy(Category $category): JsonResponse
    {
        $category->song()->delete();

        return response()->json(['ok' => true]);
    }
}
