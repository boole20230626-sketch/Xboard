<?php

namespace App\Http\Controllers\V1\Client\Concerns;

use App\Exceptions\ApiException;
use App\Exceptions\ClientApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Throwable;

trait ClientApiResponse
{
    protected function clientOk(array $data = [], int|string $code = 0, string $message = 'ok'): JsonResponse
    {
        return response()->json([
            'code' => $code,
            'message' => $message,
            'data' => $data,
            'request_id' => request()->header('X-Request-Id'),
        ]);
    }

    protected function clientFail(string $code, string $message, array $data = [], int $httpStatus = 400): JsonResponse
    {
        return response()->json([
            'code' => $code,
            'message' => $message,
            'data' => $data,
            'request_id' => request()->header('X-Request-Id'),
        ], $httpStatus);
    }

    protected function clientHandle(callable $callback): JsonResponse
    {
        try {
            return $this->clientOk($callback());
        } catch (ClientApiException $e) {
            return $this->clientFail($e->clientCode(), $e->getMessage(), $e->payload(), $e->httpStatus());
        } catch (ApiException $e) {
            return $this->clientFail('BUSINESS_ERROR', $e->getMessage(), [], $this->normalizeHttpStatus((int) $e->getCode()));
        } catch (ValidationException $e) {
            return $this->clientFail('VALIDATION_FAILED', __('Invalid parameter'), $e->errors(), 422);
        }
    }

    protected function normalizeHttpStatus(int $code): int
    {
        return $code >= 100 && $code < 600 ? $code : 400;
    }
}
