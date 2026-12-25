<?php

namespace FlareWeber\Http\Controllers\Admin;

use FlareWeber\Admin\ContentEditor;
use FlareWeber\Admin\ContentImages;
use FlareWeber\Admin\ProductRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductsController extends ApiController
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly ContentEditor $editor,
        private readonly ContentImages $images
    ) {
    }

    public function index(): JsonResponse
    {
        return response()->json($this->products->all());
    }

    public function show(int $id): JsonResponse
    {
        $product = $this->products->find($id);

        return $product === null ? $this->notFound() : response()->json($this->products->detail($product));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, [
            'title' => 'required|string|max:255',
            'price' => 'nullable|numeric|min:0|max:99999999',
        ]);

        try {
            $id = $this->products->create(trim($data['title']), isset($data['price']) ? (float) $data['price'] : null);
        } catch (\Throwable $e) {
            return $this->failed($e, 'create_failed');
        }

        return response()->json($this->products->detail($this->products->find($id)), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $product = $this->products->find($id);
        if ($product === null) {
            return $this->notFound();
        }

        $data = $this->validated($request, [
            'title' => 'sometimes|required|string|max:255',
            'slug' => 'sometimes|nullable|string|max:200',
            'is_active' => 'sometimes|boolean',
            'price' => 'sometimes|nullable|numeric|min:0|max:99999999',
            'compare_at_price' => 'sometimes|nullable|numeric|min:0|max:99999999',
            'qty' => 'sometimes|nullable|integer|min:0|max:99999999',
            'sku' => 'sometimes|nullable|string|max:100',
            'requires_shipping' => 'sometimes|boolean',
            'description' => 'sometimes|nullable|string|max:2000',
            'body' => 'sometimes|nullable|string|max:2000000',
            'meta_title' => 'sometimes|nullable|string|max:255',
            'meta_keywords' => 'sometimes|nullable|string|max:500',
            'category_ids' => 'sometimes|array',
            'category_ids.*' => 'integer|min:1',
            'options' => 'sometimes|array|max:3',
            'options.*.name' => 'required|string|max:60',
            'options.*.values' => 'required|array|min:1|max:100',
            'options.*.values.*' => 'required|string|max:80',
            'variants' => 'sometimes|array|max:100',
            'variants.*.options' => 'required|array|min:1',
            'variants.*.options.*' => 'string|max:80',
            'variants.*.sku' => 'nullable|string|max:100',
            'variants.*.price' => 'nullable|numeric|min:0|max:99999999',
            'variants.*.qty' => 'nullable|integer|min:0|max:99999999',
        ]);

        if (array_key_exists('title', $data)) {
            $data['title'] = trim($data['title']);
        }
        foreach (['price', 'compare_at_price'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = $data[$key] === null ? ($key === 'price' ? 0.0 : null) : (float) $data[$key];
            }
        }

        try {
            $redirect = $this->products->patch($product, $data);
        } catch (\InvalidArgumentException $e) {
            return $this->invalid('options', $e->getMessage());
        } catch (\Throwable $e) {
            return $this->failed($e, 'update_failed');
        }

        return response()->json($this->products->detail($this->products->find($id)) + ['redirect_added' => $redirect]);
    }

    public function destroy(int $id): JsonResponse
    {
        if ($this->products->find($id) === null) {
            return $this->notFound();
        }
        $this->products->delete($id);

        return response()->json(['deleted' => true, 'id' => $id]);
    }

    public function duplicate(int $id): JsonResponse
    {
        if ($this->products->find($id) === null) {
            return $this->notFound();
        }

        try {
            $copy = $this->products->duplicate($id);
        } catch (\Throwable $e) {
            return $this->failed($e, 'duplicate_failed');
        }

        return response()->json($this->products->detail($copy), 201);
    }

    public function addImage(Request $request, int $id): JsonResponse
    {
        if ($this->products->find($id) === null) {
            return $this->notFound();
        }
        $data = $this->validated($request, [
            'file' => 'required_without:url|file|max:' . MediaController::MAX_UPLOAD_KB,
            'url' => 'required_without:file|string|max:1000',
        ]);

        try {
            $this->images->add($id, $request->file('file'), $data['url'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return $this->invalid('file', $e->getMessage());
        } catch (\Throwable $e) {
            return $this->failed($e, 'upload_failed');
        }

        return response()->json($this->products->detail($this->products->find($id)), 201);
    }

    public function removeImage(int $id, int $image): JsonResponse
    {
        if ($this->products->find($id) === null || !$this->images->remove($id, $image)) {
            return $this->notFound();
        }

        return response()->json($this->products->detail($this->products->find($id)));
    }

    public function reorderImages(Request $request, int $id): JsonResponse
    {
        if ($this->products->find($id) === null) {
            return $this->notFound();
        }
        $data = $this->validated($request, ['ids' => 'required|array|max:200', 'ids.*' => 'integer|min:1']);
        $this->images->reorder($id, $data['ids']);

        return response()->json($this->products->detail($this->products->find($id)));
    }
}
