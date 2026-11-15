<?php

namespace App\Console\Commands;

use App\Support\IndonesianId;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Rebuilds employees.nik_hash (the NIK search and duplicate index) from the encrypted NIKs.
 * Run it after changing HRIS_BLIND_INDEX_KEY, or after rows were written without the model
 * (raw inserts, a restored backup). Safe to run any number of times.
 */
#[Signature('hris:rehash-nik')]
#[Description('Rebuild the NIK search index after changing HRIS_BLIND_INDEX_KEY')]
class RehashNik extends Command
{
    public function handle(): int
    {
        $rows = DB::table('employees')->whereNotNull('nik')->orderBy('id')->get(['id', 'employee_number', 'nik']);

        try {
            DB::transaction(function () use ($rows) {
                // Clear first, so swapping two hashes can't hit the unique index halfway.
                DB::table('employees')->update(['nik_hash' => null]);
                foreach ($rows as $row) {
                    DB::table('employees')->where('id', $row->id)
                        ->update(['nik_hash' => IndonesianId::nikHash(Crypt::decryptString($row->nik))]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            $this->error('Two employees have the same NIK. Nothing was changed. Find them with the NIK search and fix one of them first.');

            return self::FAILURE;
        }

        $this->info("Rebuilt the NIK index for {$rows->count()} ".str('employee')->plural($rows->count()).'.');

        return self::SUCCESS;
    }
}
