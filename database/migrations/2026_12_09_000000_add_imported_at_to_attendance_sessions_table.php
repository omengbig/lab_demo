<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_sessions', function (Blueprint $table) {
            // Null = session created but no attendance PDF imported yet
            $table->timestamp('imported_at')->nullable()->after('session_date');
        });

        // Every existing session was created by a PDF import
        DB::table('attendance_sessions')->update(['imported_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('attendance_sessions', function (Blueprint $table) {
            $table->dropColumn('imported_at');
        });
    }
};
