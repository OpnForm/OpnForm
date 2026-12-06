<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    public function up(): void
    {
        // The submission changes API orders submissions by updated_at: rows written without it, e.g.
        // imported, take their creation time (or now) so they can be listed.
        DB::table('form_submissions')
            ->whereNull('updated_at')
            ->select('id')
            ->chunkById(1000, function ($submissions) {
                DB::table('form_submissions')
                    ->whereIn('id', $submissions->pluck('id'))
                    ->whereNull('updated_at')
                    ->update(['updated_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)')]);
            });
    }

    public function down(): void
    {
    }
};
