<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('identity_connections', function (Blueprint $table): void {
            $table->timestamp('domain_verified_at')->nullable();
        });

        // Keep exact routing keys intact, even when historical domains differ only by case.
        DB::table('identity_connections')->update(['domain_verified_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('identity_connections', function (Blueprint $table): void {
            $table->dropColumn('domain_verified_at');
        });
    }
};
