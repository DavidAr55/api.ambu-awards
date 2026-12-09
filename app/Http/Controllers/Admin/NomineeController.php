<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Nominee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class NomineeController extends Controller
{
    /** Nominates one or several people in a category: either all of them are added or none. */
    public function store(Request $request): JsonResponse
    {
        $categoryId = $request->validate(['category_id' => ['required', 'uuid', 'exists:categories,id']])['category_id'];

        $rules = Nominee::listRules();
        array_unshift($rules['nominees'], 'required');
        $data = $request->validate($rules, Nominee::listMessages());

        $nominees = DB::transaction(
            // The lock keeps two organizers from assigning the same positions in a category.
            fn () => Category::lockForUpdate()->findOrFail($categoryId)->addNominees($data['nominees']),
        );

        return response()->json(['nominees' => $nominees], 201);
    }

    public function update(Request $request, Nominee $nominee): JsonResponse
    {
        $data = $this->normalize($request->validate($this->rules()));

        // An emptied name goes back to the person's own.
        if ($request->has('name') && $nominee->user) {
            $data['name'] = filled($data['name'] ?? null) ? $data['name'] : Nominee::defaultName($nominee->user);
        }

        DB::transaction(function () use ($nominee, $data): void {
            if (isset($data['name']) && $nominee->on_ballot) {
                Category::lockForUpdate()->findOrFail($nominee->category_id)->ensureDistinctNames([$data['name']], $nominee->id);
            }

            $nominee->update($data);
        });

        return response()->json($nominee);
    }

    public function destroy(Nominee $nominee): JsonResponse
    {
        DB::transaction(function () use ($nominee): void {
            $category = Category::lockForUpdate()->findOrFail($nominee->category_id);

            // Someone off the ballot is only there as the surprise winner, and leaves the ballot as it was.
            if ($nominee->on_ballot && $category->nominees()->count() <= Category::MIN_NOMINEES) {
                throw ValidationException::withMessages([
                    'nominees' => 'La categoría necesita al menos dos nominados: agrega a otra persona antes de quitar esta',
                ]);
            }

            $nominee->delete();
        });

        return response()->json(['ok' => true]);
    }

    private function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:60'],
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
