<?php

namespace App\Http\Controllers\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Controllers\V1\Client\Concerns\ClientApiResponse;
use App\Http\Requests\Client\ClientNodesRequest;
use App\Services\Client\ClientNodeService;

class NodeController extends Controller
{
    use ClientApiResponse;

    public function index(ClientNodesRequest $request, ClientNodeService $service)
    {
        return $this->clientHandle(fn() => $service->list($request->user(), $request));
    }
}
