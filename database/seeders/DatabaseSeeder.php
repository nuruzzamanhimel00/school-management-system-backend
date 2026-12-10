<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            RoleSeeder::class,
            SuperAdminSeeder::class,
            AcademicSeeder::class,
            ExamSeeder::class,
        ]);

        if (app()->environment('local')) {
            $this->call([DemoUserSeeder::class, AcademicDemoSeeder::class, StudentDemoSeeder::class, LearningDemoSeeder::class, EngagementDemoSeeder::class, ExamDemoSeeder::class]);
        }
    }
}
