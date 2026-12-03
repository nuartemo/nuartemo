<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TeamMemberResource;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'data' => [
                ...(new TeamMemberResource($user))->toArray($request),
                'permissions' => Permissions::for($user),
                'assignableRoles' => Permissions::assignableRoles($user),
            ],
        ]);
    }
}
