<?php

namespace App\Http\Controllers\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Controllers\V1\Client\Concerns\ClientApiResponse;
use App\Http\Resources\Client\ClientPlanResource;
use App\Services\PlanService;

class PlanController extends Controller
{
    use ClientApiResponse;

    public function index(PlanService $planService)
    {
        return $this->clientHandle(fn() => [
            'items' => ClientPlanResource::collection($planService->getAvailablePlans())->resolve(),
        ]);
    }
}
