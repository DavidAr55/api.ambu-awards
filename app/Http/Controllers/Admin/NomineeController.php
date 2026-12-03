<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Nominee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NomineeController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'uuid', 'exists:categories,id'],
            ...$this->rules(),
        ]);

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
            'name' => ['required', 'string', 'max:60'],
            'reason' => ['nullable', 'string', 'max:180'],
            'photo_url' => ['nullable', 'string', 'max:300000'],
            'order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    private function normalize(array $data): array
    {
        $data['name'] = trim($data['name']);
        $data['reason'] ??= '';
        $data['photo_url'] ??= '';

        return array_filter($data, fn ($value) => $value !== null);
    }
}
