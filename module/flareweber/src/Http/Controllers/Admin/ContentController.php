<?php

namespace FlareWeber\Http\Controllers\Admin;

use FlareWeber\Admin\ContentEditor;
use FlareWeber\Admin\ContentImages;
use FlareWeber\Admin\ContentRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pages and posts. Routes set `type` to page or post; Laravel passes it after the address parameters. */
class ContentController extends ApiController
{
    public function __construct(
        private readonly ContentRepository $content,
        private readonly ContentEditor $editor,
        private readonly ContentImages $images
    ) {
    }

    public function index(string $type): JsonResponse
    {
        return response()->json($this->content->tree($type));
    }

    public function show(int $id, string $type): JsonResponse
    {
        return $this->content->find($type, $id) === null
            ? $this->notFound()
            : response()->json($this->detail($type, $id));
    }

    public function store(Request $request, string $type): JsonResponse
    {
        $data = $this->validated($request, [
            'title' => 'required|string|max:255',
            'parent_id' => 'nullable|integer|min:0',
        ]);
        $parentId = (int) ($data['parent_id'] ?? 0) ?: null;

        if ($parentId !== null && $this->content->find('page', $parentId) === null) {
            return $this->invalid('parent_id', 'Parent page does not exist.');
        }

        try {
            $id = $this->content->create($type, trim($data['title']), $parentId);
        } catch (\Throwable $e) {
            return $this->failed($e, 'create_failed');
        }

        return response()->json($this->detail($type, $id), 201);
    }

    public function update(Request $request, int $id, string $type): JsonResponse
    {
        $row = $this->content->find($type, $id);
        if ($row === null) {
            return $this->notFound();
        }

        $data = $this->validated($request, [
            'title' => 'sometimes|required|string|max:255',
            'slug' => 'sometimes|nullable|string|max:200',
            'is_active' => 'sometimes|boolean',
            'parent_id' => 'sometimes|nullable|integer|min:0',
            'is_home' => 'sometimes|boolean',
            'description' => 'sometimes|nullable|string|max:2000',
            'body' => 'sometimes|nullable|string|max:2000000',
            'meta_title' => 'sometimes|nullable|string|max:255',
            'meta_keywords' => 'sometimes|nullable|string|max:500',
            'category_ids' => 'sometimes|array',
            'category_ids.*' => 'integer|min:1',
            'image' => 'sometimes|nullable|string|max:1000',
        ]);

        $parentId = (int) ($data['parent_id'] ?? 0);
        if ($parentId > 0) {
            if ($this->content->find('page', $parentId) === null) {
                return $this->invalid('parent_id', 'Parent page does not exist.');
            }
            if ($this->editor->isDescendant($parentId, $id)) {
                return $this->invalid('parent_id', 'A page cannot be moved inside itself.');
            }
        }
        if ($type !== 'page') {
            unset($data['is_home']);
        } elseif ((int) $row->is_home === 1 && ($data['is_active'] ?? true) === false) {
            return $this->invalid('is_active', 'Choose another home page before hiding this one.');
        }
        if ($type === 'page') {
            unset($data['body']); // pages are laid out in the visual editor
        }
        if (array_key_exists('title', $data)) {
            $data['title'] = trim($data['title']);
        }

        try {
            $redirect = $this->editor->save($row, array_diff_key($data, ['image' => 1]));
            if (array_key_exists('image', $data)) {
                $data['image'] === null ? $this->images->clear($id) : $this->images->replace($id, null, $data['image']);
            }
        } catch (\InvalidArgumentException $e) {
            return $this->invalid('image', $e->getMessage());
        } catch (\Throwable $e) {
            return $this->failed($e, 'update_failed');
        }

        return response()->json($this->detail($type, $id) + ['redirect_added' => $redirect]);
    }

    public function destroy(int $id, string $type): JsonResponse
    {
        $row = $this->content->find($type, $id);
        if ($row === null) {
            return $this->notFound();
        }
        if ((int) $row->is_home === 1) {
            return $this->invalid('id', 'Choose another home page before deleting this one.');
        }

        try {
            $this->content->delete($id);
        } catch (\Throwable $e) {
            return $this->failed($e, 'delete_failed');
        }

        return response()->json(['deleted' => true, 'id' => $id]);
    }

    public function duplicate(int $id, string $type): JsonResponse
    {
        if ($this->content->find($type, $id) === null) {
            return $this->notFound();
        }

        try {
            $copy = $this->editor->duplicate($id);
        } catch (\Throwable $e) {
            return $this->failed($e, 'duplicate_failed');
        }

        return response()->json($this->detail($type, $copy), 201);
    }

    public function reorder(Request $request, string $type): JsonResponse
    {
        $data = $this->validated($request, ['ids' => 'required|array|max:2000', 'ids.*' => 'integer|min:1']);
        $this->editor->reorder($type, $data['ids']);

        return $this->index($type);
    }

    public function image(Request $request, int $id, string $type): JsonResponse
    {
        if ($this->content->find($type, $id) === null) {
            return $this->notFound();
        }
        $data = $this->validated($request, [
            'file' => 'required_without:url|file|max:' . MediaController::MAX_UPLOAD_KB,
            'url' => 'required_without:file|string|max:1000',
        ]);

        try {
            $this->images->replace($id, $request->file('file'), $data['url'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return $this->invalid('file', $e->getMessage());
        } catch (\Throwable $e) {
            return $this->failed($e, 'upload_failed');
        }

        return response()->json($this->detail($type, $id), 201);
    }

    /** @return array<string, mixed> */
    private function detail(string $type, int $id): array
    {
        $row = $this->content->find($type, $id);
        if ($row === null) {
            return ['id' => $id];
        }

        return $this->content->present($row) + $this->editor->detail($row)
            + ['image' => $this->images->list($id)[0]['url'] ?? null];
    }
}
