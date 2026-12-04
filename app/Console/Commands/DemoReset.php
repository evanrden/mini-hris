<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Puts a public demo back to the seeded data: visitors share one Admin login, so they can end
 * everyone's employment, mark months as paid or upload files, and the seeded dates go stale
 * (review 7, security B3).
 *
 * `migrate:fresh` can't do it: DB::prohibitDestructiveCommands() blocks it in production. This
 * drops the tables itself, migrates, seeds, and clears the uploads and the cache (the
 * "leave-grants-ran:" key included, so the demo's leave is granted again).
 *
 * Only in demo mode (HRIS_DEMO=true). On a real install it refuses: it would delete the company's
 * data. Because Schema::dropAllTables() is not covered by DB::prohibitDestructiveCommands(), it
 * also asks before running in production and puts the site in maintenance mode while the tables
 * are gone, so nobody meets a half-migrated database (review 8, M3).
 */
#[Signature('hris:demo-reset {--force : Run even in production, without asking}')]
#[Description('Reset a public demo to the seeded data (HRIS_DEMO=true only)')]
class DemoReset extends Command
{
    use ConfirmableTrait;

    public function handle(): int
    {
        if (! config('hris.demo')) {
            $this->error('hris:demo-reset only runs on a demo (HRIS_DEMO=true). It would delete the company\'s data.');

            return self::FAILURE;
        }

        // A demo flag left in a production .env is exactly how a real company loses its data.
        if (! $this->confirmToProceed('Every table will be dropped and seeded with demo data')) {
            return self::FAILURE;
        }

        $this->components->info('Resetting the demo data...');

        $down = Artisan::call('down', ['--retry' => 30], $this->output) === 0;

        try {
            Schema::dropAllTables();
            Artisan::call('migrate', ['--force' => true], $this->output);
            Artisan::call('db:seed', ['--force' => true], $this->output);

            // Uploaded leave letters and half-finished Livewire uploads: fake data, nobody's to keep.
            foreach ([storage_path('app/private/leave'), storage_path('app/private/livewire-tmp'), storage_path('app/livewire-tmp')] as $dir) {
                if (File::isDirectory($dir)) {
                    File::cleanDirectory($dir);
                }
            }
            Artisan::call('cache:clear', [], $this->output);
        } finally {
            if ($down) {
                Artisan::call('up', [], $this->output);
            }
        }

        $this->components->info('The demo is back to the seeded data.');

        return self::SUCCESS;
    }
}
