<?php

namespace App\Http\Requests\Client;

use Illuminate\Validation\Rule;

class ClientEmailCodeRequest extends ClientFormRequest
{
    public function rules()
    {
        return [
            'email' => 'required|email:strict|max:191',
            'scene' => ['required', 'string', Rule::in(['bind_email', 'login', 'reset_password', 'verify_order', 'reset_subscription'])],
        ];
    }
}
