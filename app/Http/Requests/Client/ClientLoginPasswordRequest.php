<?php

namespace App\Http\Requests\Client;

use Illuminate\Validation\Rule;

class ClientLoginPasswordRequest extends ClientFormRequest
{
    public function rules()
    {
        return [
            'email' => 'required|email:strict',
            'password' => 'required|string',
            'device' => 'required|array',
            'device.device_id' => 'required|string|min:8|max:191',
            'device.device_name' => 'nullable|string|max:64',
            'device.platform' => ['required', 'string', Rule::in(['android', 'ios', 'windows', 'macos'])],
            'device.os_version' => 'nullable|string|max:64',
            'device.app_version' => 'required|string|max:32',
            'device.push_token' => 'nullable|string|max:512',
            'device.supported_modes' => 'nullable|array',
            'device.supported_modes.*' => ['string', Rule::in(['proxy', 'global', 'tun'])],
        ];
    }
}
