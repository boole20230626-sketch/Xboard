<?php

namespace App\Http\Requests\Client;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

abstract class ClientFormRequest extends FormRequest
{
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'code' => 'VALIDATION_FAILED',
            'message' => __('Invalid parameter'),
            'data' => $validator->errors()->toArray(),
            'request_id' => $this->header('X-Request-Id'),
        ], 422));
    }
}
