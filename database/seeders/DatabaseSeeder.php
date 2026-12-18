<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ContentPermissionsSeeder::class);
        $this->call(JambUtmeCatalogSeeder::class);
        $this->call(AdditionalExamCatalogSeeder::class);
        $this->call(ExamSubjectCatalogueSeeder::class);
        $this->call(ExamPilotOriginalQuestionsSeeder::class);
        $this->call(ExamPilotPricingSeeder::class);
    }
}
