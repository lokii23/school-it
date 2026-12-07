<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each column is checked first, so a re-run after a failure is safe
        if (! Schema::hasColumn('users', 'graduated_at')) {
            Schema::table('users', fn (Blueprint $t) => $t->timestamp('graduated_at')->nullable());
        }
        if (! Schema::hasColumn('users', 'graduation_label')) {
            Schema::table('users', fn (Blueprint $t) => $t->string('graduation_label', 60)->nullable());
        }
        if (! Schema::hasColumn('users', 'graduation_data')) {
            // What is needed to undo it: the old section and the irregular subjects
            Schema::table('users', fn (Blueprint $t) => $t->json('graduation_data')->nullable());
        }
        if (! Schema::hasColumn('users', 'graduated_by')) {
            Schema::table('users', fn (Blueprint $t) => $t->unsignedBigInteger('graduated_by')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['graduated_at', 'graduation_label', 'graduation_data', 'graduated_by']));
    }
};