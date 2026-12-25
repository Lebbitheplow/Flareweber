<?php

namespace FlareWeber\Http\Controllers\Admin;

use FlareWeber\Admin\MenuRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Every change answers with the full list of menus, which is small. */
class MenusController extends ApiController
{
    public function __construct(private readonly MenuRepository $menus)
    {
    }

    public function index(): JsonResponse
    {
        return response()->json($this->menus->all());
    }

    public function store(Request $request, int $menu): JsonResponse
    {
        if (!$this->menus->menuExists($menu)) {
            return $this->notFound();
        }
        $data = $this->validated($request, [
            'title' => 'sometimes|nullable|string|max:255',
            'url' => 'required_without:content_id|nullable|string|max:1000',
            'content_id' => 'required_without:url|nullable|integer|exists:content,id',
            'parent_id' => 'sometimes|nullable|integer|min:1',
        ]);

        return $this->guard(fn () => $this->menus->add($menu, $data), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (!$this->menus->itemExists($id)) {
            return $this->notFound();
        }
        $data = $this->validated($request, [
            'title' => 'sometimes|nullable|string|max:255',
            'url' => 'sometimes|nullable|string|max:1000',
            'parent_id' => 'sometimes|nullable|integer|min:0',
        ]);

        return $this->guard(fn () => $this->menus->update($id, $data));
    }

    public function destroy(int $id): JsonResponse
    {
        if (!$this->menus->itemExists($id)) {
            return $this->notFound();
        }

        return $this->guard(fn () => $this->menus->delete($id));
    }

    public function reorder(Request $request, int $menu): JsonResponse
    {
        if (!$this->menus->menuExists($menu)) {
            return $this->notFound();
        }
        $data = $this->validated($request, ['ids' => 'required|array|max:500', 'ids.*' => 'integer|min:1']);

        return $this->guard(fn () => $this->menus->reorder($menu, $data['ids']));
    }

    private function guard(callable $action, int $status = 200): JsonResponse
    {
        try {
            $action();
        } catch (\InvalidArgumentException $e) {
            return $this->invalid('url', $e->getMessage());
        } catch (\Throwable $e) {
            return $this->failed($e, 'save_failed');
        }

        return response()->json($this->menus->all(), $status);
    }
}
