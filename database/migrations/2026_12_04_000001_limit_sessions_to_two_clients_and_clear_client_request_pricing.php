<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('annonces')
            ->where('announcement_type', 'client_request')
            ->update([
                'price' => 0,
                'duration' => null,
                'max_participants' => null,
            ]);

        DB::table('annonces')
            ->where('announcement_type', 'coach_service')
            ->where('max_participants', '>', 2)
            ->update(['max_participants' => 2]);

        DB::table('visio_sessions')
            ->where('max_participants', '>', 2)
            ->update(['max_participants' => 2]);

        DB::table('visio_sessions')
            ->where('min_participants', '>', 2)
            ->update(['min_participants' => 2]);
    }

    public function down(): void
    {
        // Les anciennes valeurs ne peuvent pas être reconstruites de façon fiable.
    }
};
