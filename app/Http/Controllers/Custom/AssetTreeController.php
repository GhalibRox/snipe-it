<?php

namespace App\Http\Controllers\Custom;

use App\Http\Controllers\Controller;
use App\Services\Custom\AssetTree;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssetTreeController extends Controller
{
    /** Editor page. Routes are already limited to superusers. */
    public function edit()
    {
        return view('custom.asset-tree-edit', [
            'tree' => AssetTree::load(),
            'customised' => AssetTree::isCustomised(),
            'categories' => AssetTree::categories(),
            'statuses' => AssetTree::statuses(),
            'states' => AssetTree::STATES,
            'counts' => AssetTree::counts(),
            'defaultTree' => AssetTree::generateDefault(),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $data = $request->json()->all();
        if (! is_array($data) || ! isset($data['groups']) || ! is_array($data['groups'])) {
            return response()->json(['ok' => false, 'message' => 'Invalid tree payload'], 422);
        }
        $saved = AssetTree::save($data);

        return response()->json(['ok' => true, 'tree' => $saved, 'message' => 'Asset tree saved']);
    }

    public function reset(): JsonResponse
    {
        AssetTree::reset();

        return response()->json(['ok' => true, 'tree' => AssetTree::load(), 'message' => 'Asset tree reset to the automatic layout']);
    }
}
