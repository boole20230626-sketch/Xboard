<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('v2_client_accounts')) {
            Schema::create('v2_client_accounts', function (Blueprint $table) {
                $table->integer('id', true);
                $table->integer('user_id')->unique();
                $table->string('account_type', 32)->default('anonymous');
                $table->char('anonymous_id', 36)->unique();
                $table->integer('email_bound_at')->nullable();
                $table->integer('password_set_at')->nullable();
                $table->char('recovery_code_hash', 64)->nullable();
                $table->integer('created_device_id')->nullable();
                $table->integer('created_at');
                $table->integer('updated_at');

                $table->index(['account_type']);
                $table->index(['email_bound_at']);
            });
        }

        if (!Schema::hasTable('v2_client_devices')) {
            Schema::create('v2_client_devices', function (Blueprint $table) {
                $table->integer('id', true);
                $table->integer('user_id');
                $table->char('device_key_hash', 64);
                $table->integer('sanctum_token_id')->nullable();
                $table->string('device_name', 64)->nullable();
                $table->string('platform', 32);
                $table->string('os_version', 64)->nullable();
                $table->string('app_version', 32)->nullable();
                $table->char('push_token_hash', 64)->nullable();
                $table->integer('last_seen_at')->nullable();
                $table->integer('revoked_at')->nullable();
                $table->integer('created_at');
                $table->integer('updated_at');

                $table->unique(['user_id', 'device_key_hash'], 'client_device_user_hash_unique');
                $table->index(['user_id', 'revoked_at']);
                $table->index(['sanctum_token_id']);
                $table->index(['platform']);
            });
        }

        if (!Schema::hasTable('v2_client_order_idempotency')) {
            Schema::create('v2_client_order_idempotency', function (Blueprint $table) {
                $table->integer('id', true);
                $table->integer('user_id');
                $table->char('idempotency_key_hash', 64);
                $table->string('trade_no', 64);
                $table->char('request_hash', 64);
                $table->integer('created_at');
                $table->integer('updated_at');

                $table->unique(['user_id', 'idempotency_key_hash'], 'client_order_user_key_unique');
                $table->index(['trade_no']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_client_order_idempotency');
        Schema::dropIfExists('v2_client_devices');
        Schema::dropIfExists('v2_client_accounts');
    }
};
