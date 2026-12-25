<?php

namespace FlareWeber\Http\Controllers\Admin;

use FlareWeber\Admin\D1FormsRepository;
use FlareWeber\Models\Site;
use FlareWeber\Support\Csv;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class FormsController extends LiveDataController
{
    public function index(Request $request, Site $site): Response
    {
        $data = $this->validated($request, [
            'form' => 'sometimes|nullable|string|max:200',
            'unread' => 'sometimes|nullable|boolean',
            'before' => 'sometimes|nullable|integer|min:1',
        ]);

        return $this->live($site, function () use ($site, $data) {
            $forms = new D1FormsRepository($site);

            return response()->json($forms->page(
                $data['form'] ?? null,
                (bool) ($data['unread'] ?? false),
                isset($data['before']) ? (int) $data['before'] : null
            ) + ['forms' => $forms->forms()]);
        });
    }

    public function update(Request $request, Site $site, int $id): Response
    {
        $data = $this->validated($request, ['read' => 'required|boolean']);

        return $this->live($site, function () use ($site, $id, $data) {
            $entry = (new D1FormsRepository($site))->markRead($id, (bool) $data['read']);

            return $entry === null ? $this->notFound() : response()->json($entry);
        });
    }

    public function destroy(Site $site, int $id): Response
    {
        return $this->live($site, function () use ($site, $id) {
            (new D1FormsRepository($site))->delete($id);

            return response()->json(['deleted' => true, 'id' => $id]);
        });
    }

    public function exportCsv(Request $request, Site $site): Response
    {
        $data = $this->validated($request, ['form' => 'sometimes|nullable|string|max:200']);

        return $this->live($site, function () use ($site, $data) {
            $forms = new D1FormsRepository($site);
            $entries = [];
            $before = null;
            do {
                $page = $forms->page($data['form'] ?? null, false, $before, 500);
                array_push($entries, ...$page['entries']);
                $before = $page['next_before'];
            } while ($before !== null);

            // Forms differ in their fields, so the columns are all fields seen.
            $fields = [];
            foreach ($entries as $entry) {
                $fields += array_fill_keys(array_keys((array) $entry['data']), true);
            }
            $fields = array_map('strval', array_keys($fields));

            return Csv::download('messages-' . date('Y-m-d') . '.csv', ['Date', 'Form', ...array_map(Csv::cell(...), $fields)], array_map(
                fn (array $entry) => [$entry['created_at'], $entry['form'], ...array_map(function (string $field) use ($entry) {
                    $value = ((array) $entry['data'])[$field] ?? '';

                    return is_scalar($value) ? $value : json_encode($value);
                }, $fields)],
                $entries
            ));
        });
    }
}
