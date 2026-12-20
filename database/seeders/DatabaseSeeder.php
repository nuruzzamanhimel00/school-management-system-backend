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
            FeeSeeder::class,
            CmsDefaultsSeeder::class,
        ]);

        if (app()->environment('local')) {
            $this->call([
                DemoUserSeeder::class,
                AcademicDemoSeeder::class,
                StudentDemoSeeder::class,
                LearningDemoSeeder::class,
                EngagementDemoSeeder::class,
                ExamDemoSeeder::class,
                FeeDemoSeeder::class,
                SalaryEventDemoSeeder::class,
                OnlineExamDemoSeeder::class,
                WebsiteDemoSeeder::class,
                ComprehensiveAcademicDemoSeeder::class,
                ComprehensiveExamsLearningDemoSeeder::class,
                ComprehensiveFinanceDemoSeeder::class,
                ComprehensiveEngagementOpsDemoSeeder::class,
                DashboardDemoSeeder::class,
            ]);
        }
    }
}
