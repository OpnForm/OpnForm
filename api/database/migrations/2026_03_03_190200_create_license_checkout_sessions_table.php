<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('license_checkout_sessions', function (Blueprint $table): void {
            $table->id();
            $table->string('stripe_session_id')->unique();
            $table->string('billing_email');
            $table->string('plan')->default('self_hosted');
            $table->string('period')->default('yearly'); // monthly, yearly
            $table->foreignId('license_key_id')->nullable()->constrained('license_keys')->nullOnDelete();
            $table->string('status')->default('pending'); // pending, completed, expired
            $table->timestamp('expires_at');
            $table->timestamp('license_email_sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('license_checkout_sessions');
    }
};
