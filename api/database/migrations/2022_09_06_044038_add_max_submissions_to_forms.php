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
        Schema::table('forms', function (Blueprint $table): void {
            $table->integer('max_submissions_count')->nullable()->default(null);
            $table->string('max_submissions_reached_text')->nullable()->default('This form has now reached the maximum number of allowed submissions and is now closed.');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::table('forms', function (Blueprint $table): void {
            $table->dropColumn('max_submissions_count');
            $table->dropColumn('max_submissions_reached_text');
        });
    }
};
