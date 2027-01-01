<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->seedApplication();

            if (! app()->environment('local') || DB::table('users')->exists()) {
                return;
            }

            $timestamp = '2027-01-01 09:26:12';
            $this->createLocalAdmin($timestamp);
        });
    }

    private function seedApplication(): void
    {
        $slug = 'feature-request-demo';
        if (! DB::table('application')->where('slug', $slug)->exists()) {
            DB::table('application')->insert([
                'name' => 'Demo Feature Request Page',
                'slug' => $slug,
                'url' => 'http://localhost:5175',
                'status' => 1,
                'created_at' => '2026-12-05 19:19:21',
                'updated_at' => '2026-12-27 07:25:11',
            ]);
        }
    }

    private function createLocalAdmin(string $timestamp): void
    {
        $password = '$2y$12$D4XdaLXIeEF3wrwnUue0juuV4j9h7A6Hh.b0P886hhF8kN0fQGKH6';

        DB::table('users')->insert([
            'id' => 1,
            'name' => '',
            'email' => 'sec@here.now',
            'password' => $password,
            'is_active' => true,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }
}
