<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\AccessRules;
use App\Support\GlobalAccessRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AccessRulesController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(['data' => GlobalAccessRules::get()->toArray()]);
    }

    public function update(Request $request): JsonResponse
    {
        Gate::authorize('manage-settings');

        $validated = $request->validate(AccessRules::validationRules('rules'));
        $rules = AccessRules::fromArray($validated['rules']);
        GlobalAccessRules::put($rules);

        return response()->json(['data' => $rules->toArray(), 'message' => 'Regras globais atualizadas.']);
    }
}
