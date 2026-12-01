<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Notification;
use App\Models\NotificationPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = Notification::query()
            ->where('user_id', $this->ctx()->userId())
            ->where(fn ($q) => $q->whereNull('tenant_id')->orWhere('tenant_id', $this->tenantId()));

        if ($request->boolean('unread_only')) {
            $query->whereNull('read_at');
        }

        return $this->ok([
            'notifications' => $query->orderByDesc('created_at')->limit(100)->get(),
            'unread_count' => Notification::query()
                ->where('user_id', $this->ctx()->userId())
                ->whereNull('read_at')
                ->count(),
        ]);
    }

    public function markRead(Notification $notification): JsonResponse
    {
        abort_unless($notification->user_id === $this->ctx()->userId(), 404);
        $notification->update(['read_at' => now()]);

        return $this->ok($notification->fresh());
    }

    public function preferences(): JsonResponse
    {
        $preferences = NotificationPreference::query()
            ->where('user_id', $this->ctx()->userId())
            ->get();

        return $this->ok($preferences);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', 'in:in_app,email,sms'],
            'enabled' => ['required', 'boolean'],
        ]);

        $preference = NotificationPreference::query()->updateOrCreate(
            ['user_id' => $this->ctx()->userId(), 'channel' => $data['channel']],
            ['tenant_id' => $this->tenantId(), 'enabled' => $data['enabled']],
        );

        return $this->ok($preference);
    }
}
