<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    private const CREATED_AT = '2026-11-28 21:38:23';

    private const ADMIN_EMAIL = 'sec@here.now';

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->seedUserGroups();
            $this->seedStatuses();
            $applicationId = $this->seedApplication();
            $this->seedCategories($applicationId);

            if (app()->environment('local')) {
                if (! DB::table('users')->exists()) {
                    $this->createLocalAdmin('2027-01-01 09:26:12');
                }

                $this->seedAdminMembership($applicationId);
            }
        });
    }

    private function seedUserGroups(): void
    {
        $groups = [
            1 => ['superuser', self::CREATED_AT],
            2 => ['admins', '2026-12-12 19:25:27'],
            3 => ['members', '2026-12-12 19:25:35'],
            4 => ['guests', '2026-12-12 19:25:42'],
        ];

        foreach ($groups as $id => [$code, $updatedAt]) {
            DB::table('user_group')->insertOrIgnore([
                'user_group_id' => $id,
                'code' => $code,
                'created_at' => self::CREATED_AT,
                'updated_at' => $updatedAt,
            ]);
        }
    }

    private function seedStatuses(): void
    {
        $statuses = [
            0 => ['waiting_for_approval', 'Ellenőrzés alatt', '#3B82F6'],
            1 => ['open_for_voting', 'Szavazásra bocsátva', '#10B981'],
            2 => ['under_review', 'Felülvizsgálat alatt', '#F59E0B'],
            3 => ['planned', 'Tervezve', '#8B5CF6'],
            4 => ['in_progress', 'Fejlesztés alatt', '#10B981'],
            5 => ['merged', 'Megvalósult / Lezárva', '#6B7280'],
            6 => ['rejected', 'Elutasítva', '#EF4444'],
        ];

        foreach ($statuses as $id => [$code, $label, $color]) {
            DB::table('status')->insertOrIgnore([
                'status_id' => $id,
                'code' => $code,
                'label' => $label,
                'color' => $color,
                'created_at' => self::CREATED_AT,
                'updated_at' => self::CREATED_AT,
            ]);
        }
    }

    private function seedCategories(int $applicationId): void
    {
        $categories = [
            'devs' => ['Developers', 'Termék / app fejlesztés, UI, funkciók, technikai hibák.', '2026-12-26 13:26:57'],
            'management' => ['Management', 'Üzleti / tartalmi döntések, prioritások, szabályok (nem technikai).', '2026-12-26 13:27:05'],
        ];

        foreach ($categories as $code => [$name, $description, $updatedAt]) {
            $key = ['application_id' => $applicationId, 'code' => $code];
            if (! DB::table('category')->where($key)->exists()) {
                DB::table('category')->insert($key + [
                    'name' => $name,
                    'description' => $description,
                    'created_at' => self::CREATED_AT,
                    'updated_at' => $updatedAt,
                ]);
            }
        }
    }

    private function seedAdminMembership(int $applicationId): void
    {
        if (! DB::table('users')->where('id', 1)->where('email', self::ADMIN_EMAIL)->exists()) {
            return;
        }

        DB::table('member')->upsert([
            'user_id' => 1,
            'application_id' => $applicationId,
            'user_group_id' => 1,
            'created_at' => self::CREATED_AT,
            'updated_at' => '2026-12-29 11:35:31',
        ], ['user_id', 'application_id'], ['user_group_id']);
    }

    private function seedApplication(): int
    {
        $slug = 'feature-request-demo';
        $applicationId = DB::table('application')->where('slug', $slug)->value('application_id');

        return $applicationId ?? DB::table('application')->insertGetId([
            'name' => 'Demo Feature Request Page',
            'slug' => $slug,
            'url' => 'http://localhost:5175',
            'status' => 1,
            'created_at' => '2026-12-05 19:19:21',
            'updated_at' => '2026-12-27 07:25:11',
        ], 'application_id');
    }

    private function createLocalAdmin(string $timestamp): void
    {
        $password = '$2y$12$D4XdaLXIeEF3wrwnUue0juuV4j9h7A6Hh.b0P886hhF8kN0fQGKH6';

        DB::table('users')->insert([
            'id' => 1,
            'name' => '',
            'email' => self::ADMIN_EMAIL,
            'password' => $password,
            'is_active' => true,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }
}
