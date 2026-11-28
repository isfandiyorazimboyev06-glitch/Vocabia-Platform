<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

// The database cache store keeps expired rows (e.g. one rate-limiter row per guest that
// never came back) until something deletes them. Run daily by the scheduler (in
// production, the `scheduler` service in compose.prod.yaml runs `schedule:work`).
Artisan::command('cache:prune-expired', function () {
    $now = time();
    $cache = DB::table((string) config('cache.stores.database.table', 'cache'))->where('expiration', '<', $now)->delete();
    $locks = DB::table((string) (config('cache.stores.database.lock_table') ?? 'cache_locks'))->where('expiration', '<', $now)->delete();

    $this->info("Deleted {$cache} expired cache rows and {$locks} expired locks.");
})->purpose('Delete expired rows from the database cache store');

Schedule::command('cache:prune-expired')->daily();
