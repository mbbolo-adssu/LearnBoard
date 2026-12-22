<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Setting;
use App\Models\Term;
use App\Support\Grades;
use Illuminate\Database\Seeder;

/**
 * What a new live server needs and nothing more: school and privacy settings, the grading scale, colleges,
 * programs and terms. No accounts and no sample data. Safe to run again: it only fills in what is missing.
 * Create the first super admin with `php artisan learnboard:admin`.
 */
class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            'school.name' => 'Agusan del Sur State University',
            'school.address' => 'Bunawan, Agusan del Sur',
            'school.website' => 'https://adssu.edu.ph',
            'privacy.notice_version' => '2026-01-01',
            'privacy.dpo_name' => 'Data Protection Officer, Agusan del Sur State University',
            'privacy.pic_address' => 'Agusan del Sur State University, Agusan del Sur, Philippines',
            'privacy.response_days' => '15',
            'grading.scale' => Grades::DEFAULT_SCALE,
            'grading.passing_percent' => '75',
            'grading.base_percent' => '50',
            'auth.allow_registration' => '0',
            'ai.enabled' => '0',
        ];
        foreach ($defaults as $key => $value) {
            if (Setting::get($key) === null) {
                Setting::put($key, $value);
            }
        }

        $colleges = [
            'CCIS' => ['College of Computing and Information Sciences', ['BSCS' => 'BS Computer Science', 'BSIT' => 'BS Information Technology']],
            'CAS' => ['College of Arts and Sciences', ['BAComm' => 'BA Communication']],
        ];
        foreach ($colleges as $code => [$name, $programs]) {
            $dept = Department::firstOrCreate(['code' => $code], ['name' => $name]);
            foreach ($programs as $pCode => $pName) {
                $dept->programs()->firstOrCreate(['code' => $pCode], ['name' => $pName]);
            }
        }

        Term::firstOrCreate(['name' => '1st Semester 2026–2027'], ['starts_on' => '2026-08-10', 'ends_on' => '2026-12-18']);
        Term::firstOrCreate(['name' => '2nd Semester 2026–2027'], ['starts_on' => '2027-01-11', 'ends_on' => '2027-05-21', 'is_current' => true]);
    }
}
