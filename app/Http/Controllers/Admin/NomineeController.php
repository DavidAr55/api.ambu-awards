<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Nominee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class NomineeController extends Controller
{
    private const MAX_PER_CATEGORY = 4;

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'uuid', 'exists:categories,id'],
            'user_id' => Nominee::userRules($request->input('category_id')),
            ...$this->rules(),
        ], ['user_id.unique' => 'Esa persona ya está nominada en esta categoría']);

        if (Nominee::where('category_id', $data['category_id'])->count() >= self::MAX_PER_CATEGORY) {
            throw ValidationException::withMessages(['category_id' => 'Esta categoría ya tiene sus cuatro nominados']);
        }

        return response()->json(Nominee::create($this->normalize($data)), 201);
    }

    public function update(Request $request, Nominee $nominee): JsonResponse
    {
        $nominee->update($this->normalize($request->validate($this->rules())));

        return response()->json($nominee);
    }

    public function destroy(Nominee $nominee): JsonResponse
    {
        $nominee->delete();

        return response()->json(['ok' => true]);
    }

    private function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:180'],
            'photo_url' => ['nullable', 'string', 'max:300000'],
            'order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    private function normalize(array $data): array
    {
        $data['reason'] ??= '';
        $data['photo_url'] ??= '';

        return array_filter($data, fn ($value) => $value !== null);
    }
}
