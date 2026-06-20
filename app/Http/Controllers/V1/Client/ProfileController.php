<?php

namespace App\Http\Controllers\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Controllers\V1\Client\Concerns\ClientApiResponse;
use App\Services\Client\ClientProfileService;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    use ClientApiResponse;

    public function me(Request $request, ClientProfileService $service)
    {
        return $this->clientHandle(fn() => $service->me($request->user(), $request));
    }

    public function subscription(Request $request, ClientProfileService $service)
    {
        return $this->clientHandle(fn() => [
            'subscription' => $service->subscription($request->user()),
        ]);
    }

    public function refresh(Request $request, ClientProfileService $service)
    {
        return $this->clientHandle(fn() => [
            'subscription' => $service->subscription($request->user()),
            'nodes_etag' => sha1((string) $request->user()->id . ':' . time()),
            'refreshed_at' => now()->toIso8601String(),
        ]);
    }
}
