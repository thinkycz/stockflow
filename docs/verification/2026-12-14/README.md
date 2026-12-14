# StockFlow follow-up and release checks

This review follows [the December audit](../../audits/2026-12-13-stockflow.md) at commit `e9c9964`. All runs used local synthetic accounts and databases. No schema migration is required.

## Workflow changes

- **Needs attention** shows open counts and editable checklist tasks within staff permissions. Administrators also get separate depleted and low-stock links, failed or reviewable imports and requests for the earliest pending shift month. Counts are scoped to the current store. The section disappears when empty. [Previous dashboard](before-dashboard.png) and [updated dashboard](after-dashboard.png).
- **Forecasts** expand from item names in store inventory. The estimate uses up to eight closed intervals, requires seven observed days and flags at most seven full days of stock. Empty stock, limited history and no positive consumption have separate explanations. Financial checks expose actual and expected payouts, applicable fees and tolerance or estimate bounds. Missing matches link back to daily statements. Balance warnings explain which totals to compare with the original PDF.
- **Remember filters** is off by default. It saves structured preferences in this browser by company, account, store and page. Inventory and user directories remember sort order, workers and bank statements remember status, stock movements remember structured filters, and finance and reports remember the month. Reports also remember the selected tab. Search strings, page numbers and monetary inputs are excluded. Explicit URLs take priority. Reset clears applied filters. Forget removes the stored preference.
- **Stock entry** uses Enter for search selection and advancement from quantity, Ctrl or Command + Enter for a new line and Escape for suggestions. Drafts are stored in the tab, scoped to the login session, account, store and movement mode. The server still validates submissions. Recovery refreshes item data in groups of up to 20 authorized IDs. Check flagged rows before submitting. If a submission response was lost, verify history with an administrator before acknowledging and retrying. The server deduplicates retries of the same draft. Independently created entries have separate identifiers. [Previous blank form](before-stock-movements.png), [recovery prompt](after-stock-movements.png) and [restored entry](restored-entry.png).
- **Shifts** retains calendar and monthly coordination on the page. Dedicated components handle day editing, request actions, public links and presets.

## Local measurements

Five Chromium visits per route used the production build at 360 px with HTTP caching disabled and the service worker bypassed. The table shows medians. JavaScript bytes sum encoded resource bodies for JavaScript requests at first visible main content. Script time uses Chromium ScriptDuration. Local PHP serves uncompressed assets. The final run shared the machine with regression tests. [Raw observations](profile.csv).

| Page        | JS bytes before → after | Main content, ms | Script, ms |
| ----------- | ----------------------: | ---------------: | ---------: |
| Dashboard   |     1,042,550 → 552,727 |          60 → 66 |      4 → 3 |
| Reports     |       644,614 → 538,537 |          55 → 56 |      3 → 3 |
| Stock entry |       640,826 → 533,710 |          51 → 53 |      3 → 3 |

Dashboard JavaScript fell 47%. The readiness measurements were slightly slower in these runs. No latency improvement is claimed. The noticeboard editor loads on demand (about 120 kB gzip). Czech and Slovak load when requested (about 24 kB gzip each), with English available for fallback. Reports already load separately and the report page including its local chart implementation was about 5.4 kB gzip. An additional request to split those charts was unjustified.

## Queue release checklist

Local checks used 32 job tests with simulated provider responses. The whole job suite took 0.55 s in the baseline run. This does not measure production PDF sizes, provider latency or backlog. Use the job time limits as the local safety floor.

| Queue     | Worker default | Explicit job timeout | Redis reservation |
| --------- | -------------: | -------------------: | ----------------: |
| General   |          180 s |   Bank parsing 150 s |             240 s |
| Assistant |          150 s | Turn execution 150 s |    At least 180 s |

1. Before deployment, inspect the actual supervisor process arguments and environment for both workers. Record current timeout settings, recent slowest jobs, failures, retries and peak queue age. Check that long-running general jobs fit the shorter timeout. If they do not, increase both the worker limit and the reservation together. Leave at least 30 seconds between the reservation and the larger of worker and job limits.
2. Run `php artisan stockflow:queue:diagnose --worker-timeout=180 --assistant-timeout=150` using the **actual** worker values. This read-only command examines Laravel configuration and supplied worker limits. It does not introspect supervisor. Verify the default connection and credentials separately. Exit code 1 means the timeout configuration needs correction. A simulated 3,600-second worker against the new defaults failed as expected.
3. Check `REDIS_QUEUE_RETRY_AFTER`, `WORKER_TIMEOUT`, `ASSISTANT_WORKER_TIMEOUT` and `AI_ASSISTANT_TIMEOUT_SECONDS`. The assistant wrapper accepts a dedicated override and otherwise inherits an exported worker timeout. Keep provider generation below 150 seconds. Run `php artisan stockflow:assistant:diagnose` for the assistant heartbeat and stale-turn checks.
4. During an authorized release, drain old workers, deploy configuration and code together, refresh the Laravel configuration cache and restart both worker groups with supervisor. Recheck effective process arguments and diagnostics. Monitor failures, timed-out imports, recurring reservations, queue age and heartbeat through a representative busy period.
5. For rollback, drain affected workers, restore the previous release and known compatible overrides, refresh configuration and restart workers. Recheck timeout margins before resuming consumption. Never restore the unsafe 90-second reservation with a 3,600-second worker.

## Installed-app and physical print checklist

**Pending on real devices.** Chromium produced a [three-up voucher sheet](vouchers-sample.pdf) and [two-page payroll sample](payroll-sample.pdf) using Czech synthetic data. Both PDFs were inspected at A4 size and carry a test watermark. These codes are for an isolated test database only.

- [ ] Record iPhone and iPad models, OS versions, printer, paper size, build and tester.
- [ ] Open the installed app on both devices, sign in with a test account, open a payslip and share its PDF. Cancel once, then print. Verify the original screen and store remain available after returning.
- [ ] Print vouchers at actual size on A4 without browser headers. Check all three cut areas, text, branch addresses, expiration dates, logo and margins. Scan each QR code against the disposable fixture and compare with its printed code.
- [ ] Print full and compact payroll batches. Verify page boundaries, cut lines, no clipped totals or blank sheets, Czech diacritics, decimal commas and Kč amounts. Compare output to the on-screen records.
- [ ] Repeat the return-to-app check after switching between portrait and landscape. Record failures and corrected retest results before sign-off.

## Verification

The [screen matrix](screens.csv) checks 54 pages in Czech, English and Slovak at 360, 390, 768, 1024 and 1440 px. Each check covers successful rendering, requested locale and document overflow. It does not establish that every nested region or interaction was tested.

Ran `make fix` and `APP_ENV=testing make -o .env check` with an isolated Playwright port. The checkout uses .env.testing, so only the missing local file prerequisite was bypassed. Maximum-level PHPStan, formatting, dependency audits, type checks, production build and cache smoke checks passed. Vitest passed 160 tests, Pest passed 1,328 and Chromium passed 117. The 21 SQLite skips include 19 MySQL cases and two opt-in live-provider checks. An expanded selection on isolated MySQL 8.0.46 passed 151 tests. The suites overlap.

After correcting sort persistence and adding report tab memory, the non-browser checks and five recovery and preference browser cases passed again. The final screen sweep matched the first. Additional browser checks restored a populated item and report period, verified stale session cleanup and simulated changed stock with an unconfirmed submission. The final inherited worker timeout check rejected an unsafe override and accepted separate worker limits. PHPStan and targeted queue tests passed again.

## Pre-production follow-up

- **Stock integrity.** An unavailable transfer source requires a replacement. Restored lines with changed quantities require acknowledgement. Missing items require replacement or removal. Adjustment forms send the displayed quantity for comparison under the stock lock. Reusing a submitted request key with different values produces a history warning. Legacy commands without a request key or expected quantity retain their previous behavior.
- **Decimal accounting.** Warehouse sums now accept MySQL decimal strings. Movement totals use absolute ledger changes, including fractional adjustments, reconciliation and reversals. The previous integer column remains available for compatibility.
- **Bank review.** Save, confirm, reopen, retry and delete carry the displayed status, import generation and revision. A stale action fails under the statement lock. Copy any unsaved edits before reloading a conflicting review. Store switching offers cancellation and returns to bank history when confirmed.
- **Workers and schedules.** Worker choices use compact projections and client-side search. Attendance displays 50 options per page and payroll renders more on scroll. Requests cover the entire selected store month. The initial payload still scales with workforce size.
- **Assistant recovery.** Diagnostics and cleanup use the assistant queue reservation to determine when work is stale.

### Release sequence

Take a verified backup and time the backfill on a production-sized copy. Pause writes and drain workers during the upgrade. Apply migration 2026_12_14_000001 before starting the new code. It adds columns and a unique index and reads historical movement lines to populate totals. Headers without lines fall back to their legacy total. Deploy the matching frontend and backend together, refresh open tabs and restart workers. Old bank review forms must reload to obtain a revision. Verify a sample of fractional totals and the queue checks above before reopening writes. If reverting code, retain the additive columns and reconcile any movements written by older code before resuming the upgrade.

### Additional local evidence

- The upgrade ran on a seeded SQLite copy and an isolated MySQL 8.0.46 schema. A synthetic historical change of −0.125 backfilled to 0.125. The SQLite foreign key check returned no violations.
- Four concurrent MySQL submissions with one key returned the same movement and recorded 0.125 once. Separate MySQL batches passed 123 and 36 tests, including concurrency cases. These overlap with the default suite.
- A two-tab Chromium test preserved the newer bank save, retained the second editor's unsaved values and verified both switch cancellation and navigation back to history. An attendance fixture with 1,001 options reached page two, found the last worker and retained selection when clearing search.
- All 810 locale and viewport checks on the upgraded copy returned HTTP 200, matched the requested language and had no document-level overflow. These checks cover 54 pages, three languages and five widths.
- Final release check passed after make fix. Vitest passed 161 tests, Pest passed 1,331 and Chromium passed 118. Of 21 SQLite skips, 19 database-specific tests ran on MySQL and two live-provider tests remained disabled. The testing environment used make -o .env check to bypass only the missing local .env prerequisite.
