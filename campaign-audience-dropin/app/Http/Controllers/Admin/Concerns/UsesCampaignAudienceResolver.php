<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Models\Campaign;
use App\Models\CampaignTarget;
use App\Services\CampaignAudience\AudienceResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Drop-in helpers for CampaignsApiController.
 * Wire with: use UsesCampaignAudienceResolver;
 */
trait UsesCampaignAudienceResolver
{
    protected function audienceResolver(): AudienceResolver
    {
        return app(AudienceResolver::class);
    }

    /**
     * Full replacement for getDealsAgainstTargetAudience.
     */
    public function resolveAudiencePreviewResponse(Request $request): JsonResponse
    {
        $resolver = $this->audienceResolver();
        $campaignId = $request->campaign_id;
        $campaign = Campaign::with('tenants')->findOrFail($campaignId);
        $tenantIds = $campaign->tenants->pluck('id')->toArray();

        if (empty($tenantIds)) {
            return $this->emptyAudienceJson(false, 'No tenants associated with this campaign');
        }

        $payload = $resolver->normalizePayload($request->all());

        if (! empty($payload['is_one_off'])) {
            $validator = Validator::make($request->all(), [
                'one_off_email' => 'required|email',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid email address',
                    'errors' => $validator->errors(),
                    'data' => [],
                    'complete_data' => [],
                    'meta' => $this->emptyMeta(),
                ], 422);
            }

            $oneOff = $resolver->buildOneOffQuery($campaign, (string) $payload['one_off_email']);
            if (! $oneOff['ok']) {
                return $this->emptyAudienceJson(false, $oneOff['message'], $oneOff['status'] ?? 404);
            }

            $query = $oneOff['query'];
            $completeDeals = (clone $query)->get();
            $deals = $query->paginate((int) ($request->perPage ?? $request->per_page ?? 10));

            if ($deals->isEmpty()) {
                return $this->emptyAudienceJson(false, 'No deals found for this customer', 404);
            }

            $mappedData = $resolver->mapDealsToRows($deals->getCollection(), $campaign, true);
            $completeData = $resolver->mapDealsToRows($completeDeals, $campaign, false);

            return response()->json([
                'success' => true,
                'message' => 'Customer found and target audience applied successfully',
                'data' => $mappedData,
                'complete_data' => $completeData,
                'meta' => [
                    'current_page' => $deals->currentPage(),
                    'last_page' => $deals->lastPage(),
                    'total' => $deals->total(),
                    'per_page' => $deals->perPage(),
                ],
            ]);
        }

        if ($error = $resolver->validateHasCriteria($payload)) {
            return $this->emptyAudienceJson(false, $error, 400);
        }

        $query = $resolver->buildDealQuery($campaign, $payload);
        $completeDeals = (clone $query)->get();
        $deals = $query->paginate((int) ($request->perPage ?? $request->per_page ?? 10));

        $mappedData = $resolver->mapDealsToRows($deals->getCollection(), $campaign, true);
        $completeData = $resolver->mapDealsToRows($completeDeals, $campaign, false);

        return response()->json([
            'success' => true,
            'message' => 'Target audience applied successfully',
            'data' => $mappedData,
            'complete_data' => $completeData,
            'meta' => [
                'current_page' => $deals->currentPage(),
                'last_page' => $deals->lastPage(),
                'total' => $deals->total(),
                'per_page' => $deals->perPage(),
            ],
        ]);
    }

    /**
     * Normalize + validate filter payload for save; returns error JsonResponse or null.
     */
    public function audienceFilterPayloadOrError(Request $request): array|JsonResponse
    {
        $resolver = $this->audienceResolver();
        $payload = $resolver->normalizePayload($request->all());

        if ($error = $resolver->validateHasCriteria($payload)) {
            return response()->json([
                'success' => false,
                'message' => $error,
            ], 400);
        }

        return $payload;
    }

    /**
     * Re-resolve and materialize campaign_targets (for cron).
     * Only adds/replaces targets — does not rewrite audience_filter JSON.
     */
    public function materializeAudienceTargets(Campaign $campaign): int
    {
        $resolver = $this->audienceResolver();
        $raw = $campaign->audience_filter;
        $filter = is_array($raw) ? $raw : json_decode($raw ?? '[]', true);
        if (! is_array($filter) || ! empty($filter['is_one_off'])) {
            return 0;
        }

        $rows = $resolver->resolveTargetRows($campaign, $filter);
        if ($rows === []) {
            return 0;
        }

        CampaignTarget::where('campaign_id', $campaign->id)->delete();
        CampaignTarget::insert($rows);

        return count($rows);
    }

    protected function emptyMeta(): array
    {
        return [
            'current_page' => 1,
            'last_page' => 1,
            'total' => 0,
            'per_page' => 10,
        ];
    }

    protected function emptyAudienceJson(bool $success, string $message, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => $success,
            'message' => $message,
            'data' => [],
            'complete_data' => [],
            'meta' => $this->emptyMeta(),
        ], $status);
    }
}
