<?php

namespace App\Http\Controllers\Api\Categories;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ListCategoriesController extends Controller
{
    /**
     * List application categories
     *
     * @group Reference data
     * @queryParam application_id integer required Application from the context endpoint. Example: 1
     * @responseFile docs/examples/categories.json
     */
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'application_id' => ['required', 'integer', Rule::exists('application', 'application_id')],
        ]);

        return response()->json(Category::query()
            ->where('application_id', $validated['application_id'])
            ->orderBy('category_id')
            ->get());
    }
}
