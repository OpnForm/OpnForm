<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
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
            $table->text('editable_submissions_button_text')->default(new Expression("('Edit submission')"));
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
            $table->dropColumn('editable_submissions_button_text');
        });
    }
};
