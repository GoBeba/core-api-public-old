<?php

namespace Fleetbase\Http\Controllers\Internal\v1;

use Fleetbase\Http\Controllers\Controller;
use Fleetbase\Support\SocketCluster\SocketClusterPass;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SocketController extends Controller
{
    /**
     * The signed-in console user's pass for live updates. Null when this installation has no key.
     */
    public function pass(Request $request): JsonResponse
    {
        return new JsonResponse(['token' => SocketClusterPass::console($request->user()->uuid)]);
    }
}
