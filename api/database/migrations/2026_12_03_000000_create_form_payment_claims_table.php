<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('form_payment_claims', function (Blueprint $table): void {
            $table->string('stripe_account_id');
            $table->string('payment_intent_id');
            $table->uuid('submission_public_id');
            $table->primary(['stripe_account_id', 'payment_intent_id']);
            $table->index('payment_intent_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_payment_claims');
    }
};
