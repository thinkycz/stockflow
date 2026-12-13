# StockFlow follow-up and release checks

This review follows [the December audit](../../audits/2026-12-13-stockflow.md) at commit `e9c9964`. All runs used local synthetic accounts and databases. No schema migration is required.

## Workflow changes

- **Needs attention** shows open counts and editable checklist tasks within staff permissions. Administrators also get separate depleted and low-stock links, failed or reviewable imports and requests for the earliest pending shift month. Counts are scoped to the current store. The section disappears when empty. [Previous dashboard](before-dashboard.png) and [updated dashboard](after-dashboard.png).
- **Forecasts** expand from item names in store inventory. The estimate uses up to eight closed intervals, requires seven observed days and flags at most seven full days of stock. Empty stock, limited history and no positive consumption have separate explanations. Financial checks expose actual and expected payouts, applicable fees and tolerance or estimate bounds. Missing matches link back to daily statements. Balance warnings explain which totals to compare with the original PDF.
- **Remember filters** is off by default. It saves structured preferences in this browser by company, account, store and page. Inventory and user directories remember sort order, workers and bank statements remember status, stock movements remember structured filters, and finance and reports remember the month. Reports also remember the selected tab. Search strings, page numbers and monetary inputs are excluded. Explicit URLs take priority. Reset clears applied filters. Forget removes the stored preference.
- **Stock entry** uses Enter for search selection and advancement from quantity, Ctrl or Command + Enter for a new line and Escape for suggestions. Drafts are stored in the tab, scoped to the login session, account, store and movement mode. The server still validates submissions. Recovery refreshes item data in groups of up to 20 authorized IDs. Check flagged rows before submitting. If a submission response was lost, verify history with an administrator before acknowledging and retrying. This is a client-side duplicate submission guard. It cannot guarantee exactly-once delivery across devices. [Previous blank form](before-stock-movements.png), [recovery prompt](after-stock-movements.png) and [restored entry](restored-entry.png).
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
