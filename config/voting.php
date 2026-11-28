<?php

// Voting settings (PRD §11; default from Q11).
return [

    // Vote toggles per minute, per user (PRD §11, Q11).
    'votes_per_minute' => (int) env('VOTING_VOTES_PER_MINUTE', 30),

];
