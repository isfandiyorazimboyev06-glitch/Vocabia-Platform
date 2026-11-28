<?php

use Illuminate\Support\Facades\DB;

// Infrastructure check for the opt-in PostgreSQL group (Q10): proves `make test-pgsql`
// really runs against PostgreSQL (database vocabia_testing), not SQLite.
it('runs the pgsql group against PostgreSQL', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql')
        ->and(DB::connection()->getDatabaseName())->toBe('vocabia_testing')
        ->and(DB::scalar('select version()'))->toStartWith('PostgreSQL');
})->group('pgsql');
