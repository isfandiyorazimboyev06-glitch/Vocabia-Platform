<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Feature tests (PRD §12) run on in-memory SQLite by default (phpunit.xml).
| Tests in the `pgsql` group run only via `make test-pgsql` (Q10).
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');
