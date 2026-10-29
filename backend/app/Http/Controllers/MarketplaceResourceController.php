<?php

namespace App\Http\Controllers;

use App\MarketplaceProm;
use App\Models\MarketplaceResource;
use App\PublicDocumentCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class MarketplaceResourceController extends Controller
{
    public static function present(MarketplaceResource $item): array
    {
        return ['id' => $item->id, 'kind' => $item->kind, 'title' => $item->title, 'content' => $item->content,
            'sourceUrl' => $item->source_url, 'version' => $item->version, 'filename' => $item->filename,
            'size' => $item->size, 'status' => $item->status, 'approvedAt' => $item->approved_at?->toIso8601String(),
            'createdAt' => $item->created_at->toIso8601String(),
            'downloadUrl' => $item->path ? '/api/v1/marketplace-integrations/prom/resources/'.$item->id.'/download' : null];
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['example', 'documentation', 'solution'])], 'title' => ['required', 'string', 'max:160'],
            'content' => ['nullable', 'required_without:file', 'string', 'max:20000'],
            'source_url' => ['nullable', 'string', 'max:2000'], 'version' => ['nullable', 'string', 'max:100'],
            'file' => ['nullable', 'required_if:kind,example', 'file', 'max:10240',
                'extensions:pdf,txt,md,csv,json,xml,yml,yaml,xlsx,xls',
                'mimetypes:application/pdf,text/plain,text/markdown,text/csv,application/json,application/xml,text/xml,application/x-yaml,text/yaml,application/yaml,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel,application/zip'],
        ]);
        if (! empty($data['source_url'])) {
            abort_unless(PublicDocumentCheck::validUrl($data['source_url']), 422, 'public_https_url_required');
        }
        $path = null;
        $filename = null;
        $extension = null;
        $size = null;
        if ($file = $request->file('file')) {
            $extension = strtolower($file->getClientOriginalExtension());
            $filename = mb_substr(preg_replace('/[^\pL\pN ._-]/u', '_', basename($file->getClientOriginalName())), 0, 180);
            $path = $file->storeAs('marketplace/prom', Str::uuid().'.'.$extension, ['disk' => 'local', 'visibility' => 'private']);
            abort_unless($path, 503, 'private_storage_unavailable');
            $absolute = Storage::disk('local')->path($path);
            @chmod($absolute, 0600);
            clearstatcache(true, $absolute);
            if ((fileperms($absolute) & 0777) !== 0600) {
                Storage::disk('local')->delete($path);
                abort(503, 'private_storage_unavailable');
            }
            $size = $file->getSize();
        }
        try {
            $item = MarketplaceResource::create(['provider' => 'prom', 'kind' => $data['kind'], 'title' => $data['title'],
                'content' => $data['content'] ?? null, 'source_url' => $data['source_url'] ?? null, 'version' => $data['version'] ?? null,
                'path' => $path, 'filename' => $filename, 'extension' => $extension, 'size' => $size,
                'status' => 'draft', 'created_by' => $request->user()->id]);
        } catch (Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }
        MarketplaceProm::audit($request->user()->id, 'market_resource_created', ['provider' => 'prom', 'resource_id' => $item->id]);

        return response()->json(self::present($item), 201);
    }

    public function approve(Request $request, int $resourceId): JsonResponse
    {
        $item = MarketplaceResource::where('provider', 'prom')->where('status', 'draft')->findOrFail($resourceId);
        $item->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]);
        MarketplaceProm::audit($request->user()->id, 'market_resource_approved', ['provider' => 'prom', 'resource_id' => $item->id]);

        return response()->json(self::present($item));
    }

    public function archive(Request $request, int $resourceId): JsonResponse
    {
        $item = MarketplaceResource::where('provider', 'prom')->where('status', '!=', 'archived')->findOrFail($resourceId);
        $item->update(['status' => 'archived']);
        MarketplaceProm::audit($request->user()->id, 'market_resource_archived', ['provider' => 'prom', 'resource_id' => $item->id]);

        return response()->json(['status' => 'archived']);
    }

    public function download(int $resourceId): StreamedResponse
    {
        $item = MarketplaceResource::where('provider', 'prom')->where('status', '!=', 'archived')->findOrFail($resourceId);
        abort_unless($item->path && str_starts_with($item->path, 'marketplace/prom/') && Storage::disk('local')->exists($item->path), 404);

        return Storage::disk('local')->download($item->path, $item->filename, ['Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox", 'Cache-Control' => 'no-store, private']);
    }
}
