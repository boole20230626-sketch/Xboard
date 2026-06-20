<?php

namespace App\Http\Resources\Client;

use App\Models\ClientAccount;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClientAccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource['user'];
        /** @var ClientAccount $account */
        $account = $this->resource['account'];

        return [
            'id' => $user->id,
            'account_type' => $account->account_type,
            'protection_status' => $this->protectionStatus($account),
            'email_masked' => $this->maskedEmail($user->email),
            'has_password' => $account->password_set_at !== null,
            'created_at' => $user->created_at,
        ];
    }

    private function protectionStatus(ClientAccount $account): string
    {
        if ($account->password_set_at) {
            return 'password_set';
        }
        if ($account->email_bound_at) {
            return 'email_bound';
        }

        return 'unprotected';
    }

    private function maskedEmail(?string $email): ?string
    {
        if (!$email || str_ends_with($email, '@client.local')) {
            return null;
        }

        [$name, $domain] = explode('@', $email, 2);
        return substr($name, 0, 1) . '***@' . $domain;
    }
}
