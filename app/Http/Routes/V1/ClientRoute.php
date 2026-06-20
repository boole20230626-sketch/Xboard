<?php
namespace App\Http\Routes\V1;

use App\Http\Controllers\V1\Client\AccountController;
use App\Http\Controllers\V1\Client\AppController;
use App\Http\Controllers\V1\Client\ClientController;
use App\Http\Controllers\V1\Client\DeviceController;
use App\Http\Controllers\V1\Client\NodeController;
use App\Http\Controllers\V1\Client\OrderController;
use App\Http\Controllers\V1\Client\PaymentController;
use App\Http\Controllers\V1\Client\PlanController;
use App\Http\Controllers\V1\Client\ProfileController;
use App\Http\Controllers\V1\Client\SessionController;
use Illuminate\Contracts\Routing\Registrar;

class ClientRoute
{
    public function map(Registrar $router)
    {
        $router->group([
            'prefix' => 'client',
        ], function ($router) {
            $router->post('/bootstrap', [SessionController::class, 'bootstrap']);
            $router->post('/auth/login-password', [SessionController::class, 'loginPassword']);
            $router->post('/account/email-code', [AccountController::class, 'emailCode']);

            $router->group([
                'middleware' => 'client.user'
            ], function ($router) {
                $router->get('/me', [ProfileController::class, 'me']);
                $router->post('/logout', [SessionController::class, 'logout']);
                $router->get('/subscription', [ProfileController::class, 'subscription']);
                $router->post('/subscription/refresh', [ProfileController::class, 'refresh']);

                $router->post('/device/register', [DeviceController::class, 'register']);
                $router->get('/devices', [DeviceController::class, 'index']);
                $router->delete('/devices/{id}', [DeviceController::class, 'destroy']);

                $router->post('/account/bind-email', [AccountController::class, 'bindEmail']);
                $router->post('/account/set-password', [AccountController::class, 'setPassword']);
                $router->get('/account/protection', [AccountController::class, 'protection']);

                $router->get('/plans', [PlanController::class, 'index']);
                $router->get('/payments', [PaymentController::class, 'index']);
                $router->post('/orders', [OrderController::class, 'store']);
                $router->get('/orders/{trade_no}', [OrderController::class, 'show']);
                $router->post('/orders/{trade_no}/checkout', [OrderController::class, 'checkout']);
                $router->get('/orders/{trade_no}/status', [OrderController::class, 'status']);
                $router->post('/orders/{trade_no}/cancel', [OrderController::class, 'cancel']);

                $router->get('/nodes', [NodeController::class, 'index']);
            });

            $router->group([
                'middleware' => 'client'
            ], function ($router) {
                // Client subscription config for VPN cores.
                $router->get('/subscribe', [ClientController::class, 'subscribe'])->name('client.subscribe.legacy');
                // App legacy config.
                $router->get('/app/getConfig', [AppController::class, 'getConfig']);
                $router->get('/app/getVersion', [AppController::class, 'getVersion']);
                $router->get('/app/config', [AppController::class, 'getConfig']);
                $router->get('/app/version', [AppController::class, 'getVersion']);
            });
        });
    }
}
