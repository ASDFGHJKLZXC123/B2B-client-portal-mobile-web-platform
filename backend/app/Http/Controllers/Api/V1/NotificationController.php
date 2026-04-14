<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    /**
     * GET /api/v1/notifications
     *
     * Paginated list — unread first, then read.
     */
    public function index(Request $request): JsonResponse
    {
        $notifications = auth('api')->user()
            ->notifications()                       // Notifiable trait provides this
            ->orderByRaw('read_at IS NOT NULL')     // unread (null) first
            ->orderByDesc('created_at')
            ->paginate(20);

        return NotificationResource::collection($notifications)
            ->additional(['meta' => [
                'unread_count' => auth('api')->user()->unreadNotifications()->count(),
            ]])
            ->response();
    }

    /**
     * POST /api/v1/notifications/{id}/read
     *
     * Mark a single notification as read.
     */
    public function markRead(DatabaseNotification $notification): JsonResponse
    {
        $this->authorizeNotification($notification);

        $notification->markAsRead();

        return response()->json(['ok' => true]);
    }

    /**
     * POST /api/v1/notifications/read-all
     *
     * Mark every unread notification as read.
     */
    public function markAllRead(Request $request): JsonResponse
    {
        auth('api')->user()->unreadNotifications->markAsRead();

        return response()->json(['ok' => true]);
    }

    /**
     * DELETE /api/v1/notifications/{id}
     *
     * Dismiss (delete) a notification.
     */
    public function destroy(DatabaseNotification $notification): JsonResponse
    {
        $this->authorizeNotification($notification);

        $notification->delete();

        return response()->json(['ok' => true]);
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    private function authorizeNotification(DatabaseNotification $notification): void
    {
        $user = auth('api')->user();

        abort_unless(
            $notification->notifiable_id === $user->id
            && $notification->notifiable_type === $user::class,
            403,
            'You may not access this notification.',
        );
    }
}
