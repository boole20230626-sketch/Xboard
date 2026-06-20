<?php

namespace App\Http\Controllers\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Controllers\V1\Client\Concerns\ClientApiResponse;
use App\Http\Requests\Client\ClientBootstrapRequest;
use App\Http\Requests\Client\ClientLoginPasswordRequest;
use App\Services\Client\ClientAuthService;
use App\Services\Client\ClientDeviceService;
use Illuminate\Http\Request;

class SessionController extends Controller
{
    use ClientApiResponse;

    public function bootstrap(ClientBootstrapRequest $request, ClientAuthService $service)
    {
        return $this->clientHandle(fn() => $service->bootstrap($request->bearerToken(), $request->validated()));
    }

    public function loginPassword(ClientLoginPasswordRequest $request, ClientAuthService $service)
    {
        return $this->clientHandle(fn() => $service->loginPassword(
            $request->input('email'),
            $request->input('password'),
            $request->validated('device')
        ));
    }

    public function logout(Request $request, ClientDeviceService $service)
    {
        return $this->clientHandle(function () use ($request, $service) {
            $token = $request->user()->currentAccessToken();
            $tokenId = isset($token->id) ? (int) $token->id : null;
            $service->revokeCurrent(
                $request->user(),
                $tokenId,
                $request->header('X-Device-Id')
            );

            return ['logged_out' => true];
        });
    }
}
