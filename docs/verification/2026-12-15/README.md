# StockFlow management reports and history checks

The comparison baseline is `6eb64c9`. All checks used local test data. Recipe margins and replenishment are outside this release.

## What to verify

1. Open a shared calendar and check its summary against the full month. The regression fixture has 1,001 shifts. Follow item, inventory count, statement version and Slack digest histories past the first page. Check that filters survive navigation and that equal timestamps produce a stable order.
2. As an administrator, open Reports and select variance. Inspect differences, unknown costs, estimated amounts and the source movement. The trend covers six months for the selected locations. Item and direction filters narrow the details. Consumption and opening balances do not count as losses. Each month applies its own reversal cutoff.
3. Compare active retail stores with the preceding month. Verify that warehouses are separate and that inactive locations require explicit inclusion. Check a closed period against its snapshot.
4. Follow the company attention link on the dashboard. Open a flagged record in its owning workflow. Limited accounts must have no access to the three management reports, including direct URLs. The new views send no notifications and perform no writes.

The recurring flag requires negative non-consumption differences in at least two of the latest three counts for the item at the location. The loss increase indicator uses any positive increase in known monetary losses over the previous month. The dashboard suppresses the increase when either month has unvalued losses.

## Local validation

- Ran `APP_ENV=testing make fix` and `APP_ENV=testing make -o .env check`. The checkout has only the testing environment available for these checks. The Make override skips provisioning a local .env file. PHPStan, format checks, audits, type checking, production build and deployment smoke checks passed. Vitest passed 163 tests. Pest passed 1,349 with 24 skips on SQLite.
- On a separate socket-only MySQL 8.0.46 server, 63 selected tests passed with 398 assertions. These include the 22 MySQL concurrency cases skipped on SQLite, histories, reports and query budgets. The suites overlap. The two live provider tests were not run.
- All 121 Chromium tests passed. The new navigation and layout tests cover English, Czech and Slovak at desktop, tablet and phone widths. A separate populated check showed 55 losses at 1.25 Kč each for 68.75 Kč total. The second page held five rows. At 390 px the source movement opened without horizontal page overflow.
- Queue configuration diagnostics passed locally. This does not establish live Redis connectivity or worker health.

## Performance

The SQLite fixture includes 1,000 items and 10,000 movement lines. These are sample controller and Inertia response times, excluding deferred dashboard data. Reproduce the query checks with `APP_ENV=testing php -d memory_limit=512M vendor/bin/pest --filter='management query budgets'` on a disposable testing database.

| Screen            | Queries | Local ms |
| ----------------- | ------: | -------: |
| Dashboard         |      27 |     45.3 |
| Shifts            |       8 |      4.2 |
| Attendance report |       7 |      2.9 |
| Bank statement    |       7 |      2.1 |
| Inventory history |       5 |     12.0 |
| Variance          |      12 |    103.7 |
| Store comparison  |      67 |    111.1 |
| Exceptions        |      10 |      3.3 |

The comparison took about 7.24 seconds on SQLite before indexing movement lines by movement ID. MySQL already used its foreign-key index according to EXPLAIN. Only the SQLite connection loads the lookup migration in `database/sqlite-migrations`. It checks for an existing index first. Production MySQL needs no schema change for this release. A separate 32-worker fixture exposed 38 attendance queries. Batching breaks brought that case within the 15-query limit.

The variance page receives the full selected and previous months’ rows and shows 50 at a time. Comparison computes two periods per location. Monitor response size and latency with larger months and more locations.

The built JavaScript grew from 1,923,243 to 1,953,657 bytes. The app entry was 77,251 bytes and dashboard was 27,947 bytes. The frontend check enforces a 10% growth ceiling for each measurement and checks static imports for report dependencies. Across three local Chromium visits, median times to a visible heading were 40 ms for Reports, 60 ms for comparison, 42 ms for variance and 34 ms for exceptions. The deferred dashboard attention link appeared in 70 ms. These are local observations, not production targets.

## Restore, release and rollback

- `make verify-restore` passed. It starts a private MySQL server, migrates a blank schema, writes a synthetic receipt, dumps and restores into a second schema, compares ordered dumps and checks the joined item and movement line for quantity 0.125 and value 1.54. It removes its temporary server and data on exit. This requires local MySQL server and client tools.
- An SQLite upgrade rehearsal preserved a pre-existing fractional movement and its value. The index was present after migration and the foreign key check returned no violations.
- Before a production release, verify an actual backup in isolation. Record the previous revision and matching assets. Apply `php artisan migrate --force` through the release workflow, deploy matching assets, restart workers and run the live queue checks. Confirm the role restrictions, totals and links above.
- To roll back application changes, restore the previous release and assets together and restart workers. The additive index is compatible with the previous version. If removal is necessary, review the migration batch first. The SQLite down method targets only the named lookup index.
