<?php

namespace App\Http\Requests\Client;

use App\Models\Plan;
use App\Services\PlanService;
use Illuminate\Validation\Rule;

class ClientStoreOrderRequest extends ClientFormRequest
{
    public function rules()
    {
        return [
            'plan_id' => 'required|integer|exists:v2_plan,id',
            'period' => ['required', 'string', Rule::in(array_merge(PlanService::getNewPeriods(), array_keys(Plan::LEGACY_PERIOD_MAPPING)))],
            'order_type' => ['required', 'string', Rule::in(['new', 'renew', 'upgrade', 'reset_traffic'])],
            'coupon_code' => 'nullable|string|max:64',
        ];
    }
}
