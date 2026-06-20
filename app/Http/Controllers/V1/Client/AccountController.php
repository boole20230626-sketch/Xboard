<?php

namespace App\Http\Controllers\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Controllers\V1\Client\Concerns\ClientApiResponse;
use App\Http\Requests\Client\ClientBindEmailRequest;
use App\Http\Requests\Client\ClientEmailCodeRequest;
use App\Http\Requests\Client\ClientSetPasswordRequest;
use App\Services\Client\ClientAuthService;
use App\Services\Client\ClientProfileService;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    use ClientApiResponse;

    public function emailCode(ClientEmailCodeRequest $request, ClientAuthService $service)
    {
        return $this->clientHandle(fn() => $service->sendEmailCode(
            $request->input('email'),
            $request->input('scene')
        ));
    }

    public function bindEmail(ClientBindEmailRequest $request, ClientAuthService $service)
    {
        return $this->clientHandle(fn() => $service->bindEmail(
            $request->user(),
            $request->input('email'),
            $request->input('email_code')
        ));
    }

    public function setPassword(ClientSetPasswordRequest $request, ClientAuthService $service)
    {
        return $this->clientHandle(fn() => $service->setPassword(
            $request->user(),
            $request->input('password'),
            $request->input('email_code')
        ));
    }

    public function protection(Request $request, ClientProfileService $service)
    {
        return $this->clientHandle(function () use ($request, $service) {
            $account = $service->ensureAccount($request->user());
            return ['account' => $service->account($request->user(), $account)];
        });
    }
}
