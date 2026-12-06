<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // Which submission of which form was deleted and when, without any of its data, so an API
        // client that keeps a copy of the submissions can tell what to remove.
        Schema::create('form_submission_deletions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('form_id');
            $table->unsignedBigInteger('submission_id');
            $table->string('status', 20);
            $table->timestamp('deleted_at');

            $table->index(['form_id', 'deleted_at', 'id'], 'form_submission_deletions_form_time_index');
            $table->index('deleted_at', 'form_submission_deletions_time_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_submission_deletions');
    }
};
