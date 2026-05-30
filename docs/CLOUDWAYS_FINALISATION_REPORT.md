# CourierBid Cloudways Finalisation Report

Date: 2026-05-30

## Verdict

Current verdict: **ready for controlled Cloudways staging upload only; not ready for public production launch**.

The theme and custom marketplace plugin pass the current local build/runtime checks, and dangerous marketplace actions remain disabled. However, this WordPress Studio workspace contains local SQLite/Studio configuration and seeded test data with referential-integrity issues. Do not upload this directory as-is over a live Cloudways production site.

## Checks Run

| Area | Result | Notes |
|---|---:|---|
| Tailwind build | Pass | `npm run tw:build` and `npm run tw:build:min` completed successfully. |
| JavaScript syntax | Pass | `node --check assets/js/portal-live.js` completed successfully. |
| IDE lints | Pass | No linter errors reported for the theme, plugin, or docs. |
| WordPress runtime | Pass | WordPress `7.0`; active theme `courierbid-theme`; active plugin `courierbid-marketplace`. |
| REST health | Pass | `/wp-json/courierbid/v1/health` returned `200`. |
| Protected REST routes as guest | Pass | `/me`, `/jobs`, `/jobs/feed`, `/admin/summary`, and `/admin/payout-readiness` returned `401`. |
| Debug display | Pass | `WP_DEBUG=false`. |
| PHP CLI syntax check | Not available | Local `php` CLI is unavailable, so direct `php -l` checks could not run. |
| Git status | Blocked | This workspace is not a Git repository. |

## Deployment Blockers

| Blocker | Severity | Required action before production |
|---|---:|---|
| Local Studio SQLite drop-in is present at `wp-content/db.php` | Critical | Do not upload the Studio database drop-in to Cloudways. Use Cloudways MySQL/MariaDB config and keep Studio-only files out of production. |
| `wp-config.php` contains placeholder salts and Studio-style config comments | Critical | Generate host-specific salts and configure Cloudways database credentials/server settings. Do not reuse local config as production config. |
| Seeded marketplace data has invalid user references | Critical | Clean/reseed production/staging data before trusted QA. Current counts include `52` invalid job customers, `52` invalid bid couriers, `27` invalid proof couriers, and `10` invalid payout couriers. |
| Private storage is under `wp-content/courierbid-private` | High | It is protected by `.htaccess` and `index.php`, but production should move private proof/document storage outside the web root or to private R2/S3 before enabling real uploads. |
| Demo/example UI remains visible in portal screens | High | Hide or clearly retain as staging-only before public launch. |
| Webhook replay/race-condition QA remains incomplete | High | Run signed Stripe test webhook replay and duplicate action checks against clean staging fixtures. |
| Latest Figma source only exposes cover page through MCP | Medium | Restore full Figma pages/node URLs before claiming final design parity. |

## Safe Upload Scope

For Cloudways staging, upload only the project-owned runtime code after reviewing the files:

- `wp-content/plugins/courierbid-marketplace`
- `wp-content/themes/courierbid-theme`

Do not upload these local-only/runtime-sensitive items as part of a production replacement:

- `wp-content/db.php`
- Studio SQLite integration/must-use files
- Local database files or seeded local data
- `wp-config.php` from this Studio workspace
- `wp-content/courierbid-private` contents, unless intentionally migrating staging-only test files
- `wp-content/themes/courierbid-theme/node_modules`

## Safety State

- Live Stripe mode is not enabled.
- Stripe Connect transfers are not implemented.
- Courier payout release still returns disabled state.
- Protected marketplace REST routes reject guests.
- Proof files now use `cbm-private://` references in the delivery flow.
- Public launch remains blocked until data, private storage, webhook QA, and production configuration are completed.

## Recommended Cloudways Sequence

1. Create or use a Cloudways staging app, not the live production app.
2. Back up the Cloudways application files and database.
3. Upload only the custom plugin and custom theme listed above.
4. Keep Cloudways `wp-config.php`; add generated WordPress salts and environment-specific constants there.
5. Activate `courierbid-marketplace` and `courierbid-theme`.
6. Confirm database migrations create the `cbm_*` tables on MySQL/MariaDB.
7. Seed a small clean QA dataset with valid customer, courier, job, bid, payment, proof, dispute, refund, and payout-readiness rows.
8. Run authenticated customer, courier, and admin route checks.
9. Replay Stripe test webhooks with valid signatures.
10. Verify no private files are publicly readable.
11. Keep payout release, live Stripe, and contact reveal disabled until all production launch blockers are cleared.
