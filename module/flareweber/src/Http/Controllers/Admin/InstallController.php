<?php

namespace FlareWeber\Http\Controllers\Admin;

use FlareWeber\Admin\InstallSettings;
use FlareWeber\Migration\BundleArchive;
use FlareWeber\Migration\SitesExporter;
use FlareWeber\Migration\SitesImporter;
use FlareWeber\Models\Site;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Install-wide lists and moving sites between installs. */
class InstallController extends ApiController
{
    private const MAX_IMPORT_KB = 2097152;

    public function templates(): JsonResponse
    {
        return response()->json(InstallSettings::templates());
    }

    public function currencies(): JsonResponse
    {
        return response()->json(InstallSettings::currencies());
    }

    public function countries(): JsonResponse
    {
        return response()->json(InstallSettings::countries());
    }

    public function export(Request $request, SitesExporter $exporter): Response
    {
        $data = $this->validated($request, [
            'site' => 'sometimes|nullable|integer|min:1',
            'media' => 'sometimes|nullable|boolean',
        ]);

        $sites = Site::query()->with(['deployments', 'cloudflareConnection'])
            ->when(!empty($data['site']), fn ($q) => $q->whereKey($data['site']))
            ->get();
        if (!empty($data['site']) && $sites->isEmpty()) {
            return $this->notFound('site_not_found');
        }

        set_time_limit(0);
        $file = tempnam(sys_get_temp_dir(), 'fw-export-');
        try {
            $exporter->writeZip($file, $exporter->bundle($sites), (bool) ($data['media'] ?? true));
        } catch (\Throwable $e) {
            @unlink($file);

            return $this->failed($e, 'export_failed');
        }

        return response()->download($file, 'flareweber-' . date('Y-m-d') . '.zip', ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    public function import(Request $request, SitesImporter $importer, BundleArchive $archive): JsonResponse
    {
        $this->validated($request, ['file' => 'required|file|extensions:zip,json|max:' . self::MAX_IMPORT_KB]);
        $upload = $request->file('file');
        $path = $upload->getRealPath();
        $isZip = strtolower($upload->getClientOriginalExtension()) === 'zip';
        set_time_limit(0);

        try {
            $bundle = $isZip ? $archive->readJson($path) : json_decode((string) file_get_contents($path), true);
            if (!is_array($bundle)) {
                return $this->invalid('file', 'That file is not a FlareWeber export.');
            }
            $result = $importer->import($bundle);
            $media = $isZip
                ? $archive->extractMedia($path, rtrim(base_path(), '/') . '/userfiles/media')
                : ['written' => 0, 'skipped' => 0];
        } catch (\InvalidArgumentException $e) {
            return $this->invalid('file', $e->getMessage());
        } catch (\Throwable $e) {
            return $this->failed($e, 'import_failed');
        }

        $warnings = $result['notes'];
        if ($result['skipped'] > 0) {
            $warnings[] = $result['skipped'] . ' site(s) already existed and were not imported again.';
        }
        if ($result['content_kept'] > 0) {
            $warnings[] = $result['content_kept'] . ' page(s), post(s) or product(s) already existed at the same address and were kept as they are.';
        }
        if ($result['starter_replaced'] > 0) {
            $warnings[] = 'The unused starter pages were moved to the trash.';
        }
        if ($media['skipped'] > 0) {
            $warnings[] = $media['skipped'] . ' media file(s) were already here or are not allowed.';
        }
        if ($result['sites'] > 0) {
            $warnings[] = 'Connect Cloudflare, Stripe and email again before publishing. Keys are never part of an export.';
            $warnings[] = 'Publishing creates a new site on Cloudflare. A site published from the old install stays online, and its orders and customers stay with it.';
        }

        return response()->json([
            'sites' => $result['sites'],
            'content' => $result['content'],
            'media' => $media['written'],
            'warnings' => $warnings,
        ]);
    }
}
