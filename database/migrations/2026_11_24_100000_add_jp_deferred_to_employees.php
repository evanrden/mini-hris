<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The employee chose to take the JP pension when they stop work, so JP goes on after the
 * pension age, for at most 3 years (PP 45/2015 Pasal 15(4), docs/research/17 §7).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->boolean('jp_deferred')->default(false)->after('husband_no_income');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('jp_deferred');
        });
    }
};
