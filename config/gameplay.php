<?php

// Gameplay settings (PRD §6, §11; defaults from Q11).
return [

    // Strict mode: extra time the server allows past seconds_per_question to absorb
    // network latency (PRD §6 "grace", Q11: 1.5 s). Casual mode has no grace (Q4).
    'grace_ms' => (int) env('GAMEPLAY_GRACE_MS', 1500),

    // Run starts per minute, per user or per guest token + IP (PRD §11, Q11).
    'run_starts_per_minute' => (int) env('GAMEPLAY_RUN_STARTS_PER_MINUTE', 30),

    // Backstop for guests: run starts per minute per IP, whatever the guest token
    // (owner decision M3a #3). A client that never sends the cookie gets a new token,
    // and so a new per-token bucket, on every request.
    // 600 so a classroom of guests behind one IP can play and retry freely (owner
    // decision 2026-11-28; was 120).
    'guest_run_starts_per_minute_per_ip' => (int) env('GAMEPLAY_GUEST_RUN_STARTS_PER_MINUTE_PER_IP', 600),

];
