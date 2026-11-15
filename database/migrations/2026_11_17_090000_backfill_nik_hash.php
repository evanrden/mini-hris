<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * Employees seeded before this fix have an encrypted NIK but no nik_hash (the seeder ran
 * without model events), so NIK search and the duplicate check skipped them. Rebuild it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Artisan::call('hris:rehash-nik');
    }

    public function down(): void
    {
        // Nothing to undo: the hash is derived from the NIK.
    }
};
