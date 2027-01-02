<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    /**
     * Create an application category
     *
     * @group Administration
     * @authenticated
     * @queryParam application_id integer required Application that owns the category. Example: 1
     * @bodyParam code string required Unique lowercase snake_case code. Example: feature_request
     * @bodyParam name string required Category name. Example: Feature request
     * @bodyParam description string required Category description. Example: Suggestions for new features.
     * @response 201 {"category_id":7,"code":"feature_request","name":"Feature request","description":"Suggestions for new features.","application_id":1}
     */
    public function store(Request $request): JsonResponse
    {
        $applicationId = $this->applicationId($request);
        $this->authorizeForApplication($request, $applicationId);
        $validated = $this->validatedBody($request, [
            'code' => [
                'required',
                'string',
                'max:255',
                'regex:/\A[a-z][a-z0-9]*(?:_[a-z0-9]+)*\z/',
                Rule::unique('category', 'code')->where('application_id', $applicationId),
            ],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
        ], ['application_id']);

        $category = new Category;
        $category->code = $validated['code'];
        $category->name = $validated['name'];
        $category->description = $validated['description'];
        $category->application_id = $applicationId;
        $category->save();

        return response()->json($category, 201);
    }

    /**
     * Update an application category
     *
     * Only name and description can be changed. The category must belong to the requested application.
     *
     * @group Administration
     * @authenticated
     * @urlParam categoryId integer required Category ID. Example: 7
     * @queryParam application_id integer required Application that owns the category. Example: 1
     * @bodyParam name string required Category name. Example: Feature request
     * @bodyParam description string required Category description. Example: Suggestions for new features.
     * @response 200 {"category_id":7,"code":"feature_request","name":"Feature request","description":"Suggestions for new features.","application_id":1}
     */
    public function update(Request $request, int $categoryId): JsonResponse
    {
        $applicationId = $this->applicationId($request);
        $this->authorizeForApplication($request, $applicationId);
        $category = Category::query()
            ->where('application_id', $applicationId)
            ->findOrFail($categoryId);
        $validated = $this->validatedBody($request, [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
        ], ['code', 'application_id']);

        $category->name = $validated['name'];
        $category->description = $validated['description'];
        $category->save();

        return response()->json($category);
    }

    private function applicationId(Request $request): int
    {
        $validated = Validator::make(
            ['application_id' => $request->query('application_id')],
            ['application_id' => ['required', 'integer', Rule::exists('application', 'application_id')]],
        )->validate();

        return (int) $validated['application_id'];
    }

    private function authorizeForApplication(Request $request, int $applicationId): void
    {
        abort_unless($request->user()->can('is-admin-for-application', $applicationId), 403);
    }

    private function validatedBody(Request $request, array $rules, array $readOnlyFields): array
    {
        $payload = $request->isJson() ? $request->json()->all() : $request->request->all();
        $errors = [];

        foreach ($readOnlyFields as $field) {
            if (array_key_exists($field, $payload)) {
                $errors[$field] = ["The {$field} field cannot be changed."];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return Validator::make($payload, $rules)->validate();
    }
}
