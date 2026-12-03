<?php

namespace App\Http\Controllers;

use App\Models\Nominee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class NomineeController extends Controller
{
    private const MAX_PER_CATEGORY = 4;

    /** Any signed-in user can suggest a nominee while the category has room. */
    public function nominate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'uuid', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:60'],
            'reason' => ['nullable', 'string', 'max:180'],
            'photo_url' => ['nullable', 'string', 'max:300000'],
        ]);

        $count = Nominee::where('category_id', $data['category_id'])->count();

        if ($count >= self::MAX_PER_CATEGORY) {
            throw ValidationException::withMessages(['category_id' => 'Esta categoría ya tiene sus cuatro nominados']);
        }

        $nominee = Nominee::create([
            'category_id' => $data['category_id'],
            'name' => trim($data['name']),
            'reason' => trim($data['reason'] ?? ''),
            'photo_url' => $data['photo_url'] ?? '',
            'order' => $count,
        ]);

        return response()->json($nominee, 201);
    }
}
