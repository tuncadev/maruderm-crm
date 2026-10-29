<?php

namespace App\Http\Controllers;

use App\MarketplaceProm;
use App\Models\MarketplaceConnection;
use App\Models\MarketplaceProfile;
use App\Models\MarketplaceResource;
use App\PublicDocumentCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MarketplaceController extends Controller
{
    public function show(): JsonResponse
    {
        $profile = MarketplaceProfile::find('prom');

        return response()->json([
            'provider' => 'prom', 'apiDocumentationUrl' => $profile?->api_documentation_url ?? MarketplaceProm::API_DOCS,
            'importDocumentationUrl' => $profile?->import_documentation_url ?? MarketplaceProm::IMPORT_DOCS,
            'ymlDocumentationUrl' => MarketplaceProm::YML_DOCS, 'revision' => $profile?->revision ?? 0,
            'urlChecks' => $profile?->url_checks ?? (object) [],
            'connections' => MarketplaceConnection::where('provider', 'prom')->orderBy('id')->get()->map(fn ($item) => MarketplaceProm::connection($item)),
            'resources' => MarketplaceResource::where('provider', 'prom')->where('status', '!=', 'archived')->latest('id')->get()->map(fn ($item) => MarketplaceResourceController::present($item)),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $data = $request->validate([
            'api_documentation_url' => ['required', 'string', 'max:2000'], 'import_documentation_url' => ['required', 'string', 'max:2000'],
            'revision' => ['required', 'integer', 'min:0'],
        ]);
        foreach (['api_documentation_url', 'import_documentation_url'] as $key) {
            abort_unless(PublicDocumentCheck::validUrl($data[$key]), 422, 'public_https_url_required');
        }
        DB::transaction(function () use ($data, $request): void {
            $profile = MarketplaceProfile::whereKey('prom')->lockForUpdate()->first() ?? new MarketplaceProfile(['provider' => 'prom', 'revision' => 0]);
            abort_if((int) $data['revision'] !== (int) $profile->revision, 409, 'settings_changed');
            $profile->fill($data);
            $profile->revision++;
            $profile->url_checks = null;
            $profile->save();
            MarketplaceProm::audit($request->user()->id, 'market_documentation_saved', ['provider' => 'prom']);
        });

        return $this->show();
    }

    public function checkUrl(Request $request, PublicDocumentCheck $checker): JsonResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(['api', 'import'])]]);
        $profile = MarketplaceProfile::firstOrCreate(['provider' => 'prom'], ['api_documentation_url' => MarketplaceProm::API_DOCS, 'import_documentation_url' => MarketplaceProm::IMPORT_DOCS, 'revision' => 0]);
        $field = $data['kind'] === 'api' ? 'api_documentation_url' : 'import_documentation_url';
        $result = $checker->check($profile->$field);
        DB::transaction(function () use ($profile, $data, $result): void {
            $current = MarketplaceProfile::whereKey('prom')->lockForUpdate()->firstOrFail();
            abort_if($current->revision !== $profile->revision, 409, 'settings_changed');
            $current->url_checks = [...($current->url_checks ?? []), $data['kind'] => $result];
            $current->save();
        });

        return response()->json($result);
    }

    public function agentContext(): JsonResponse
    {
        $profile = MarketplaceProfile::find('prom');

        return response()->json(['provider' => 'prom', 'referenceDataOnly' => true, 'phase' => 'connectivity_only',
            'apiDocumentationUrl' => $profile?->api_documentation_url ?? MarketplaceProm::API_DOCS,
            'importDocumentationUrl' => $profile?->import_documentation_url ?? MarketplaceProm::IMPORT_DOCS,
            'resources' => MarketplaceResource::where('provider', 'prom')->where('status', 'approved')->orderBy('id')->get()->map(fn ($item) => MarketplaceResourceController::present($item)),
        ]);
    }
}
