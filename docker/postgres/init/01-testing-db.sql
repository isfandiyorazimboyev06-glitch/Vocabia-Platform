-- Runs once, only when the `pgdata` volume is first initialised.
-- A separate database for the optional `--group=pgsql` tests (Q10), so tests that
-- reset their database can never touch development data.
CREATE DATABASE vocabia_testing;
