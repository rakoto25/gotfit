<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visio_sessions', function (Blueprint $table) {
            $table->foreignId('pack_session_id')
                ->nullable()
                ->after('reservation_id')
                ->unique()
                ->constrained('pack_sessions')
                ->nullOnDelete();
        });

        Schema::table('pack_sessions', function (Blueprint $table) {
            $table->foreignId('visio_session_id')
                ->nullable()
                ->after('pack_id')
                ->unique()
                ->constrained('visio_sessions')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pack_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('visio_session_id');
        });

        Schema::table('visio_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pack_session_id');
        });
    }
};
