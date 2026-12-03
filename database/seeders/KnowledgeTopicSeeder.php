<?php

namespace Database\Seeders;

use App\Models\KnowledgeTopic;
use Illuminate\Database\Seeder;

class KnowledgeTopicSeeder extends Seeder
{
    public function run(): void
    {
        KnowledgeTopic::syncFromConfig();
    }
}
