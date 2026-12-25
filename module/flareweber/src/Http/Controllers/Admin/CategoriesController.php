<?php

namespace FlareWeber\Http\Controllers\Admin;

use FlareWeber\Admin\CategoryRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoriesController extends ApiController
{
    public function __construct(private readonly CategoryRepository $categories)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $data = $this->validated($request, ['type' => ['sometimes', Rule::in(CategoryRepository::TYPES)]]);

        return response()->json($this->categories->list($data['type'] ?? 'product'));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, [
            'title' => 'required|string|max:255',
            'parent_id' => 'sometimes|nullable|integer|min:1',
            'type' => ['required', Rule::in(CategoryRepository::TYPES)],
        ]);

        return $this->guard(function () use ($data) {
            $id = $this->categories->create(trim($data['title']), $data['parent_id'] ?? null, $data['type']);

            return response()->json($this->present($id), 201);
        });
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if ($this->categories->find($id) === null) {
            return $this->notFound();
        }
        $data = $this->validated($request, [
            'title' => 'sometimes|required|string|max:255',
            'slug' => 'sometimes|required|string|max:200',
            'parent_id' => 'sometimes|nullable|integer|min:0',
        ]);

        return $this->guard(function () use ($id, $data) {
            $this->categories->update($id, $data);

            return response()->json($this->present($id));
        });
    }

    public function destroy(int $id): JsonResponse
    {
        if ($this->categories->find($id) === null) {
            return $this->notFound();
        }
        $this->categories->delete($id);

        return response()->json(['deleted' => true, 'id' => $id]);
    }

    /** @return array<string, mixed> */
    private function present(int $id): array
    {
        $row = $this->categories->find($id);

        return [
            'id' => $id,
            'title' => (string) $row->title,
            'slug' => (string) $row->url,
            'parent_id' => (int) $row->parent_id,
        ];
    }

    private function guard(callable $action): JsonResponse
    {
        try {
            return $action();
        } catch (\InvalidArgumentException $e) {
            return $this->invalid('parent_id', $e->getMessage());
        } catch (\Throwable $e) {
            return $this->failed($e, 'save_failed');
        }
    }
}
