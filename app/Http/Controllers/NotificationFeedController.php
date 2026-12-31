<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationFeedController extends Controller
{
    public function feed(): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['unread_count' => 0, 'items' => []]);
        }

        $unreadCount = $user->unreadNotifications()->count();
        $items = $user->notifications()
            ->latest()
            ->limit(10)
            ->get()
            ->map(function ($n) {
                $data = (array) $n->data;

                return [
                    'id' => $n->id,
                    'title' => (string) ($data['title'] ?? 'System Update'),
                    'message' => (string) ($data['message'] ?? ''),
                    'url' => (string) ($data['url'] ?? '#'),
                    'decision' => $data['decision'] ?? null,
                    'read' => $n->read_at !== null,
                    'time_ago' => $n->created_at?->diffForHumans() ?? '',
                ];
            })
            ->values();

        return response()->json([
            'unread_count' => $unreadCount,
            'items' => $items,
        ]);
    }

    public function markRead(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            abort(401);
        }

        $id = $request->input('id');
        if (filled($id)) {
            $user->unreadNotifications()->where('id', (string) $id)->update(['read_at' => now()]);
        } else {
            $user->unreadNotifications()->update(['read_at' => now()]);
        }

        return response()->json(['ok' => true, 'unread_count' => $user->unreadNotifications()->count()]);
    }
}
