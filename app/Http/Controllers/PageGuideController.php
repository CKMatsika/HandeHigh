<?php

namespace App\Http\Controllers;

use App\Services\PageGuideAIService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PageGuideController extends Controller
{
    public function guide(Request $request, PageGuideAIService $guideService): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            abort(401);
        }

        $validated = $request->validate([
            'page_path' => ['required', 'string', 'max:255'],
            'page_title' => ['nullable', 'string', 'max:150'],
            'visible_actions' => ['nullable', 'array', 'max:25'],
            'visible_actions.*' => ['nullable', 'string', 'max:60'],
            'question' => ['nullable', 'string', 'max:400'],
        ]);

        $roles = method_exists($user, 'getRoleNames') ? $user->getRoleNames()->implode(', ') : 'User';
        $roleLabel = $roles !== '' ? ucwords(str_replace(['-', '_'], ' ', $roles)) : 'Staff Member';
        $permissions = method_exists($user, 'getAllPermissions')
            ? $user->getAllPermissions()->pluck('name')->values()->all()
            : [];

        $response = $guideService->guide(
            $validated['page_path'],
            (string) ($validated['page_title'] ?? ''),
            $roleLabel,
            (array) ($validated['visible_actions'] ?? []),
            $validated['question'] ?? null,
            $permissions,
        );

        return response()->json($response);
    }
}
