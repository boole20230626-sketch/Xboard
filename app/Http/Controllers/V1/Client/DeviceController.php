<?php

namespace App\Http\Controllers\V1\Client;

use App\Exceptions\ClientApiException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\V1\Client\Concerns\ClientApiResponse;
use App\Http\Requests\Client\ClientBootstrapRequest;
use App\Http\Resources\Client\ClientDeviceResource;
use App\Services\Client\ClientDeviceService;
use Illuminate\Http\Request;

class DeviceController extends Controller
{
    use ClientApiResponse;

    public function register(ClientBootstrapRequest $request, ClientDeviceService $service)
    {
        return $this->clientHandle(function () use ($request, $service) {
            $device = $service->register($request->user(), $request->validated());
            $device->setAttribute('is_current', true);

            return ['device' => ClientDeviceResource::make($device)->resolve()];
        });
    }

    public function index(Request $request, ClientDeviceService $service)
    {
        return $this->clientHandle(function () use ($request, $service) {
            $devices = ClientDeviceResource::collection($service->listForUser($request->user()))->resolve();

            return [
                'device_limit' => $request->user()->device_limit,
                'device_used' => count($devices),
                'devices' => $devices,
                'items' => $devices,
            ];
        });
    }

    public function destroy(int $id, Request $request, ClientDeviceService $service)
    {
        return $this->clientHandle(function () use ($id, $request, $service) {
            $device = $service->revoke($request->user(), $id);
            if (!$device) {
                throw new ClientApiException('DEVICE_NOT_FOUND', '设备不存在', 404);
            }

            return ['device' => ClientDeviceResource::make($device)->resolve()];
        });
    }
}
