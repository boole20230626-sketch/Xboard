<?php

namespace App\Http\Requests\Client;

use Illuminate\Validation\Rule;

class ClientNodesRequest extends ClientFormRequest
{
    public function rules()
    {
        return [
            'mode' => ['nullable', 'string', Rule::in(['proxy', 'global', 'tun'])],
            'region' => 'nullable|string|max:32',
            'etag' => 'nullable|string|max:128',
        ];
    }
}
