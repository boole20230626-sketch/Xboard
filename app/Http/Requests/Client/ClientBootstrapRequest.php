<?php

namespace App\Http\Requests\Client;

use Illuminate\Validation\Rule;

class ClientBootstrapRequest extends ClientFormRequest
{
    public function rules()
    {
        return [
            'device_id' => 'required|string|min:8|max:191',
            'device_name' => 'nullable|string|max:64',
            'platform' => ['required', 'string', Rule::in(['android', 'ios', 'windows', 'macos'])],
            'os_version' => 'nullable|string|max:64',
            'app_version' => 'required|string|max:32',
            'push_token' => 'nullable|string|max:512',
            'supported_modes' => 'nullable|array',
            'supported_modes.*' => ['string', Rule::in(['proxy', 'global', 'tun'])],
        ];
    }
}
