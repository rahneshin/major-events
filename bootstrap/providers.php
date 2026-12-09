<?php

use App\Providers\AiServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\KnowledgeIndexServiceProvider;
use App\Providers\NotificationServiceProvider;

return [
    AppServiceProvider::class,
    NotificationServiceProvider::class,
    KnowledgeIndexServiceProvider::class,
    AiServiceProvider::class,
];
