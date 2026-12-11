<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each column is checked first, so a re-run after a failure is safe
        if (! Schema::hasColumn('exams', 'recorded_at')) {
            Schema::table('exams', fn (Blueprint $t) => $t->timestamp('recorded_at')->nullable());
        }
        if (! Schema::hasColumn('exams', 'recorded_by')) {
            // No foreign key on purpose
            Schema::table('exams', fn (Blueprint $t) => $t->unsignedBigInteger('recorded_by')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('exams', fn (Blueprint $t) => $t->dropColumn(['recorded_at', 'recorded_by']));
    }
};