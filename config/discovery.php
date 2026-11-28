<?php

// Discovery settings (PRD §7, §8; Q8).
return [

    // Explore page size (Q8: 24 per page, numbered pagination).
    'explore_per_page' => 24,

    // Below this many counted runs, general stats show "Not enough plays yet" (PRD §7)
    // and the suggestion score uses a neutral stats term (PRD §8).
    'min_counted_runs' => 10,

    // PRD §8 suggestions: one mixed list on the quiz page.
    'suggestions' => [
        'limit' => 12,
        'per_creator' => 3,
        'neutral_stats' => 0.5,
        'weights' => [
            'author' => (float) env('DISCOVERY_W_AUTHOR', 3),
            'stats' => (float) env('DISCOVERY_W_STATS', 2),
            'votes' => (float) env('DISCOVERY_W_VOTES', 1),
        ],
    ],

];
