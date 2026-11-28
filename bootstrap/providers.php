<?php

use App\Modules\Analytics\AnalyticsServiceProvider;
use App\Modules\Discovery\DiscoveryServiceProvider;
use App\Modules\Gameplay\GameplayServiceProvider;
use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\Progress\ProgressServiceProvider;
use App\Modules\Quizzes\QuizzesServiceProvider;
use App\Modules\Voting\VotingServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,

    // Modules (app/Modules/*), in dependency order.
    IdentityServiceProvider::class,
    QuizzesServiceProvider::class,
    ProgressServiceProvider::class,
    GameplayServiceProvider::class,
    VotingServiceProvider::class,
    DiscoveryServiceProvider::class,
    AnalyticsServiceProvider::class,
];
