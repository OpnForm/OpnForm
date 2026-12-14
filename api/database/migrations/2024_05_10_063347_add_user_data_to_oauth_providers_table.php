<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::table('oauth_providers', function (Blueprint $table): void {
            $table->string('email')->after('provider_user_id')->nullable();
            $table->string('name')->after('email')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::table('oauth_providers', function (Blueprint $table): void {
            $table->dropColumn('email');
            $table->dropColumn('name');
        });
    }
};
