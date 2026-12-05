<?php

namespace App\Http\Controllers\Api\Categories;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\JsonResponse;

class ListCategoriesController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(Category::query()
            ->orderBy('category_id')
            ->get());
    }
}
