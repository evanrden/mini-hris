<?php

namespace Database\Seeders;

use App\Models\Holiday;
use App\Services\HolidayCalendar;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Official national holidays (hari libur nasional) and cuti bersama, from the yearly
 * SKB 3 Menteri (Menteri Agama, Menteri Ketenagakerjaan, Menteri PANRB).
 * Real data, not demo data: the migration loads it on every install.
 *
 * Each September the government publishes the next year: add it here and run
 * `php artisan db:seed --class=HolidaySeeder` (safe to run again; company holidays stay).
 */
class HolidaySeeder extends Seeder
{
    /** @var array<int, array{source: string, national: list<array{0: string, 1: string}>, cuti_bersama: list<array{0: string, 1: string}>}> */
    public const OFFICIAL = [
        2026 => [
            // https://www.setneg.go.id/baca/index/inilah_skb_3_menteri_libur_nasional_dan_cuti_bersama_2026
            'source' => 'SKB 3 Menteri No. 1497/2025, 2/2025, 5/2025 (19 Sep 2025)',
            'national' => [
                ['2026-01-01', 'Tahun Baru 2026 Masehi'],
                ['2026-01-16', 'Isra Mikraj Nabi Muhammad SAW'],
                ['2026-02-17', 'Tahun Baru Imlek 2577 Kongzili'],
                ['2026-03-19', 'Hari Suci Nyepi (Tahun Baru Saka 1948)'],
                ['2026-03-21', 'Idulfitri 1447 H'],
                ['2026-03-22', 'Idulfitri 1447 H'],
                ['2026-04-03', 'Wafat Yesus Kristus'],
                ['2026-04-05', 'Kebangkitan Yesus Kristus (Paskah)'],
                ['2026-05-01', 'Hari Buruh Internasional'],
                ['2026-05-14', 'Kenaikan Yesus Kristus'],
                ['2026-05-27', 'Iduladha 1447 H'],
                ['2026-05-31', 'Hari Raya Waisak 2570 BE'],
                ['2026-06-01', 'Hari Lahir Pancasila'],
                ['2026-06-16', '1 Muharam Tahun Baru Islam 1448 H'],
                ['2026-08-17', 'Proklamasi Kemerdekaan'],
                ['2026-08-25', 'Maulid Nabi Muhammad SAW'],
                ['2026-12-25', 'Kelahiran Yesus Kristus'],
            ],
            'cuti_bersama' => [
                ['2026-02-16', 'Tahun Baru Imlek 2577 Kongzili'],
                ['2026-03-18', 'Hari Suci Nyepi (Tahun Baru Saka 1948)'],
                ['2026-03-20', 'Idulfitri 1447 H'],
                ['2026-03-23', 'Idulfitri 1447 H'],
                ['2026-03-24', 'Idulfitri 1447 H'],
                ['2026-05-15', 'Kenaikan Yesus Kristus'],
                ['2026-05-28', 'Iduladha 1447 H'],
                ['2026-12-24', 'Kelahiran Yesus Kristus'],
            ],
        ],
        2027 => [
            // https://setneg.go.id/baca/index/inilah_skb_3_menteri_libur_nasional_dan_cuti_bersama_2027
            'source' => 'SKB 3 Menteri No. 1205/2026, 3/2026, 2/2026 (15 Sep 2026)',
            'national' => [
                ['2027-01-01', 'Tahun Baru 2027 Masehi'],
                ['2027-01-05', 'Isra Mikraj Nabi Muhammad SAW'],
                ['2027-02-06', 'Tahun Baru Imlek 2578 Kongzili'],
                ['2027-03-08', 'Hari Suci Nyepi (Tahun Baru Saka 1949)'],
                ['2027-03-10', 'Idulfitri 1448 H'],
                ['2027-03-11', 'Idulfitri 1448 H'],
                ['2027-03-26', 'Wafat Yesus Kristus'],
                ['2027-03-28', 'Kebangkitan Yesus Kristus (Paskah)'],
                ['2027-05-01', 'Hari Buruh Internasional'],
                ['2027-05-06', 'Kenaikan Yesus Kristus'],
                ['2027-05-17', 'Iduladha 1448 H'],
                ['2027-05-20', 'Hari Raya Waisak 2571 BE'],
                ['2027-06-01', 'Hari Lahir Pancasila'],
                ['2027-06-06', '1 Muharam Tahun Baru Islam 1449 H'],
                ['2027-08-15', 'Maulid Nabi Muhammad SAW'],
                ['2027-08-17', 'Proklamasi Kemerdekaan'],
                ['2027-12-25', 'Kelahiran Yesus Kristus'],
                ['2027-12-26', 'Isra Mikraj Nabi Muhammad SAW'],
            ],
            'cuti_bersama' => [
                ['2027-02-05', 'Tahun Baru Imlek 2578 Kongzili'],
                ['2027-03-09', 'Idulfitri 1448 H'],
                ['2027-03-12', 'Idulfitri 1448 H'],
                ['2027-03-15', 'Idulfitri 1448 H'],
                ['2027-03-25', 'Wafat Yesus Kristus'],
                ['2027-05-18', 'Iduladha 1448 H'],
                ['2027-05-19', 'Hari Raya Waisak 2571 BE'],
                ['2027-12-24', 'Kelahiran Yesus Kristus'],
            ],
        ],
    ];

    public function run(): void
    {
        $now = now();
        $rows = [];
        foreach (self::OFFICIAL as $year) {
            foreach (['national' => Holiday::NATIONAL, 'cuti_bersama' => Holiday::CUTI_BERSAMA] as $key => $type) {
                foreach ($year[$key] as [$date, $name]) {
                    $rows[] = ['date' => $date, 'name' => $name, 'type' => $type, 'created_at' => $now, 'updated_at' => $now];
                }
            }
        }

        // One row per date. The official calendar wins over a company day off on the same date.
        DB::table('holidays')->upsert($rows, ['date'], ['name', 'type', 'updated_at']);
        app(HolidayCalendar::class)->flush();
    }
}
