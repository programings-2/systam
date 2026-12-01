<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Announcement;
use App\Models\PlatformFeatureFlag;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlatformSettingsController extends ApiController
{
    public function flags(): JsonResponse
    {
        return $this->ok(PlatformFeatureFlag::query()->orderBy('key')->get());
    }

    public function storeFlag(Request $request): JsonResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9_.-]+$/', 'unique:platform_feature_flags,key'],
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'enabled' => ['sometimes', 'boolean'],
            'metadata' => ['nullable', 'array'],
        ]);

        $flag = PlatformFeatureFlag::query()->create($data);
        AuditLogger::log('platform.feature_flag_created', $flag, $data);

        return $this->created($flag);
    }

    public function updateFlag(Request $request, PlatformFeatureFlag $flag): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'enabled' => ['sometimes', 'boolean'],
            'metadata' => ['sometimes', 'nullable', 'array'],
        ]);

        $flag->update($data);
        AuditLogger::log('platform.feature_flag_updated', $flag, ['keys' => array_keys($data)]);

        return $this->ok($flag->fresh());
    }

    public function announcements(): JsonResponse
    {
        return $this->ok(Announcement::query()->orderByDesc('created_at')->get());
    }

    public function storeAnnouncement(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'severity' => ['sometimes', 'in:info,success,warning,critical'],
            'audience' => ['sometimes', 'in:all,tenants,platform'],
            'is_active' => ['sometimes', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ]);

        $announcement = Announcement::query()->create([...$data, 'created_by' => $this->ctx()->userId()]);
        AuditLogger::log('platform.announcement_created', $announcement, ['title' => $announcement->title]);

        return $this->created($announcement);
    }

    public function updateAnnouncement(Request $request, Announcement $announcement): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'body' => ['sometimes', 'string', 'max:5000'],
            'severity' => ['sometimes', 'in:info,success,warning,critical'],
            'audience' => ['sometimes', 'in:all,tenants,platform'],
            'is_active' => ['sometimes', 'boolean'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date'],
        ]);

        $announcement->update($data);
        AuditLogger::log('platform.announcement_updated', $announcement, ['keys' => array_keys($data)]);

        return $this->ok($announcement->fresh());
    }

    public function destroyAnnouncement(Announcement $announcement): JsonResponse
    {
        $announcement->delete();
        AuditLogger::log('platform.announcement_deleted', null, ['announcement_id' => $announcement->id]);

        return $this->ok(['message' => 'تم حذف الإعلان']);
    }

    public function activeAnnouncements(Request $request): JsonResponse
    {
        $audience = $this->ctx()->isPlatformStaff ? 'platform' : 'tenants';
        $now = now();

        return $this->ok(Announcement::query()
            ->where('is_active', true)
            ->whereIn('audience', ['all', $audience])
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->orderByDesc('created_at')
            ->limit(10)
            ->get());
    }
}
