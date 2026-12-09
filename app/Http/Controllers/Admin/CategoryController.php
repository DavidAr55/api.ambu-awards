<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Nominee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CategoryController extends Controller
{
    /** Creates a category together with its nominees. */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $nominees = $request->validate(Nominee::listRules(), Nominee::listMessages())['nominees'] ?? [];

        $category = DB::transaction(function () use ($data, $nominees) {
            $category = Category::create($data);
            $category->addNominees($nominees);

            return $category;
        });

        return response()->json($category->load('nominees'), 201);
    }

    public function update(Request $request, Category $category): JsonResponse
    {
        $category->update($this->validated($request));

        return response()->json($category);
    }

    /**
     * Fixes who wins the category whatever the votes say: a nominee on the ballot
     * (`nominee_id`) or someone off it (`nominee`, a person or a guest). Nobody else
     * sees it until the results are revealed.
     */
    public function setSurpriseWinner(Request $request, Category $category): JsonResponse
    {
        $rules = [
            'nominee_id' => ['required_without:nominee', 'nullable', 'uuid'],
            'nominee' => ['required_without:nominee_id', 'nullable', 'array'],
        ];

        if ($request->filled('nominee')) {
            $rules += Nominee::entryRules('nominee.');
        }

        $data = $request->validate($rules, [
            'nominee_id.required_without' => 'Elige quién gana',
            ...Nominee::listMessages(),
        ]);

        $winner = DB::transaction(fn () => Category::lockForUpdate()->findOrFail($category->id)->setSurpriseWinner($data));

        return response()->json($winner);
    }

    /** Leaves the category to the votes again. */
    public function clearSurpriseWinner(Category $category): JsonResponse
    {
        DB::transaction(fn () => Category::lockForUpdate()->findOrFail($category->id)->setSurpriseWinner(null));

        return response()->json(['ok' => true]);
    }

    public function destroy(Category $category): JsonResponse
    {
        $category->delete();

        return response()->json(['ok' => true]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:60'],
            'emoji' => ['nullable', 'string', 'max:8'],
            'description' => ['nullable', 'string', 'max:180'],
            'order' => ['required', 'integer', 'min:0'],
        ]);

        $data['emoji'] ??= '🏆';
        $data['description'] ??= '';

        return $data;
    }
}
