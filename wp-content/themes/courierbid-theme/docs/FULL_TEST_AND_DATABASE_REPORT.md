# CourierBid Full Test And Database Report

Date: 2026-05-30

## 1. Executive Summary

This was a verification and reporting pass only. No backend marketplace logic, UI styling, Stripe mode, payout release, Stripe Connect transfer, destructive admin action, private contact reveal, role permission, private file access, or audit-log behavior was changed.

Runtime, theme loading, plugin loading, REST health, Tailwind builds, JavaScript syntax, role capability gates, REST guest permission checks, frontend smoke checks, and documentation copies passed.

The project is not launch-ready. The main blockers are local database integrity issues in seeded/staging data, missing private proof storage directories, incomplete private-file table coverage, and incomplete end-to-end verification with real authenticated browser sessions and Stripe webhook simulation.

## 2. Environment Checks

| Check | Result | Evidence | Risk | Fix needed |
|---|---:|---|---|---|
| WordPress version | Pass | `studio wp core version` returned `7.0` | Low | None |
| PHP version | Pass | WP runtime PHP `8.4.20` | Low | None |
| Active theme | Pass | `courierbid-theme` active, version `0.1.0` | Low | None |
| Active plugin | Pass | `courierbid-marketplace` active, version `0.1.0` | Low | None |
| Permalink structure | Pass | `/%postname%/` | Low | None |
| Search engine visibility | Pass | `blog_public=1` | Low | None |
| Rewrite rules | Pass | 94 rewrite rules | Low | None |
| REST health | Pass | `/wp-json/courierbid/v1/health` returned `200` | Low | None |
| Debug mode | Pass | `WP_DEBUG=false` | Low | None |
| Tailwind files | Pass | `tailwind.css=7461`, `tailwind.min.css=5686` bytes | Low | None |
| PHP CLI syntax | Not available | `php_cli=unavailable` | Medium | Install PHP CLI if direct `php -l` checks are required |
| Private proof directory | Fail | `/wp-content/uploads/courierbid-private-proofs` missing | High | Create secured private storage path before proof launch |
| Private file directory | Fail | `/wp-content/uploads/courierbid-private` missing | High | Create secured private storage path before document/proof launch |

## 3. PHP, JS, And Build Checks

| File/check | Pass/Fail | Error | Fix needed |
|---|---:|---|---|
| `npm run tw:build` | Pass | None | None |
| `npm run tw:build:min` | Pass | None | None |
| `node --check assets/js/portal-live.js` | Pass | None | None |
| IDE lints for theme/plugin/docs | Pass | No linter errors | None |
| WordPress runtime load | Pass | Theme functions and plugin class loaded | None |
| PHP CLI syntax | Not run | PHP CLI unavailable | Add PHP CLI or CI PHP lint job |

## 4. Database Schema Checks

Actual table prefix: `wp_`.

| Table | Exists | Required columns | Indexes | Row count | Orphans/issues | Risk | Fix needed |
|---|---:|---|---|---:|---|---|---|
| `wp_cbm_jobs` | Yes | Includes `id`, `customer_id`, route fields, `status`, accepted bid, timestamps, payout fee fields | Primary, customer/status/date indexes | 54 | 52 jobs with invalid customer references | Critical | Clean or reseed job data with valid users |
| `wp_cbm_job_items` | Yes | Job/item/detail columns | Primary, `job_id` | 0 | Empty | Low | None |
| `wp_cbm_bids` | Yes | `job_id`, `courier_id`, amount, status, timestamps, pence fields | Primary, job/courier/status indexes | 54 | 52 bids with invalid courier references | Critical | Clean or reseed bid data with valid courier users |
| `wp_cbm_vehicles` | Yes | Courier, vehicle, status, timestamps | Primary, courier/status | 0 | Empty | Medium | Seed only when courier onboarding is tested |
| `wp_cbm_courier_documents` | Yes | Courier, type, URL, review/status fields | Primary, courier/status | 0 | Uses `file_url`; private document access must be hardened | High | Do not launch document uploads until private storage exists |
| `wp_cbm_tracking_events` | Yes | Job/courier/event/status/location/timestamps | Primary, job/courier/status/date | 6 | No orphan check failures reported | Low | None |
| `wp_cbm_proofs` | Yes | `job_id`, `courier_id`, `proof_type`, `file_url`, signature/location fields | Primary, job/courier/proof type | 27 | 27 proofs with invalid courier references; 6 delivered/completed jobs without delivery proof | Critical | Clean or reseed proof data; verify proof lifecycle |
| `wp_cbm_payments` | Yes | Job/customer/courier/bid/Stripe/status/refund/idempotency/pence fields | Primary, job/courier/status/Stripe/idempotency | 42 | 4 paid or later-state jobs without payment row | Critical | Fix seeded state/payment consistency |
| `wp_cbm_payouts` | Yes | Job/courier/payment/Stripe/status/amount/failure fields | Primary, courier/status/payment/Stripe refs | 10 | 10 payouts with invalid courier references | Critical | Clean or reseed payout data |
| `wp_cbm_disputes` | Yes | Job/customer/courier/reason/status/resolution/admin/timestamps | Primary, job/status/customer/courier | 13 | No invalid job references | Medium | Continue dispute workflow testing |
| `wp_cbm_messages` | Yes | Job/sender/receiver/message/type/date | Primary, job/sender/receiver | 0 | Empty | Low | None |
| `wp_cbm_reviews` | Yes | Job/reviewer/reviewee/rating/status/date | Primary, job/users/status | 0 | Empty | Low | None |
| `wp_cbm_notifications` | Yes | User/type/title/message/read/date | Primary, user/read/date | 0 | Empty | Low | None |
| `wp_cbm_audit_logs` | Yes | User/action/object/message/IP/date | Primary, object/date indexes | 115 | No missing action/object rows | Medium | Add missing audit event coverage listed below |
| `wp_cbm_courier_profiles` | Yes | Courier verification, Stripe readiness, stats, service radius | Primary, courier/status/Stripe account | 15 | More profiles than courier users, likely seeded mismatch | High | Reconcile profiles with valid courier users |
| `wp_cbm_platform_settings` | Yes | Key/value/autoload/timestamps | Primary, setting key | 4 | No issue found | Low | None |
| `wp_cbm_webhook_events` | Yes | Provider/event/payload/processed/retry fields | Primary, event/provider/type/date | 6 | No issue found | Medium | Continue webhook replay/idempotency tests |
| `wp_cbm_payment_methods` | Yes | User/Stripe customer/method/card/status/timestamps | Primary, user/Stripe/status | 0 | Empty | Low | None |
| `wp_cbm_refunds` | Yes | Job/payment/dispute/customer/courier/Stripe/status/reason/idempotency fields | Primary, job/payment/dispute/customer/courier/status/Stripe/idempotency | 5 | No invalid payment/dispute refs found | Medium | Test refund flow with clean fixture data |
| `wp_cbm_private_files` | No | Not present | Not present | N/A | Expected by request but not implemented as table | High | Decide whether private files stay service-only or add migration |
| `wp_cbm_delivery_proofs` | No | Not present | Not present | N/A | Actual table is `wp_cbm_proofs` | Low | Document naming or add compatibility view only if needed |
| `wp_cbm_couriers` | No | Not present | Not present | N/A | Couriers use WP users + `wp_cbm_courier_profiles` | Low | Document model; no table needed if architecture remains user-based |

Note: the Studio SQLite integration rejected direct `PRAGMA` introspection through `$wpdb`; fallback `DESCRIBE` checks provided the schema evidence above. This is a tooling limitation, not a marketplace table failure.

## 5. Database Integrity Checks

| Integrity rule | Pass/Fail | Count | Example IDs | Risk | Fix needed |
|---|---:|---:|---|---|---|
| Jobs without valid customer ID | Fail | 52 | Not mutated in this pass | Critical | Clean seeded jobs or create valid test customers |
| Bids without valid job ID | Pass | 0 | N/A | Low | None |
| Bids without valid courier ID | Fail | 52 | Not mutated in this pass | Critical | Clean seeded bids or create valid couriers |
| Jobs with more than one accepted bid | Pass | 0 | N/A | Low | None |
| Payments without valid job | Pass | 0 | N/A | Low | None |
| Payments without valid bid | Pass | 0 | N/A | Low | None |
| Paid/assigned/delivered/completed jobs without payment row | Fail | 4 | Not mutated in this pass | Critical | Reconcile job/payment state |
| Proofs without valid job | Pass | 0 | N/A | Low | None |
| Proofs without valid courier | Fail | 27 | Not mutated in this pass | Critical | Reconcile proof courier refs |
| Delivered/completed jobs without delivery proof | Fail | 6 | Not mutated in this pass | Critical | Reconcile delivered/completed state or proof records |
| Payouts without valid job | Pass | 0 | N/A | Low | None |
| Payouts without valid courier | Fail | 10 | Not mutated in this pass | Critical | Reconcile payout courier refs |
| Payout-ready rows with active disputes | Pass | 0 | N/A | Medium | Continue testing with clean fixtures |
| Refunds without valid payment | Pass | 0 | N/A | Low | None |
| Refunds without valid dispute when present | Pass | 0 | N/A | Low | None |
| Disputes without valid job | Pass | 0 | N/A | Low | None |
| Audit logs missing action/object fields | Pass | 0 | N/A | Low | None |

## 6. Role And Capability Checks

Roles and capabilities exist:

- `cbm_customer`: `cbm_access_customer_portal`
- `cbm_courier`: `cbm_access_courier_portal`
- `administrator`: all marketplace admin capabilities including `cbm_access_admin`, `cbm_manage_payments`, `cbm_manage_payouts`, `cbm_manage_disputes`, `cbm_view_audit_logs`, and `cbm_manage_settings`

User counts:

- Customers: 8
- Couriers: 6
- Administrators: 1

| Role | Route/action | Expected | Actual | Pass/Fail | Risk | Fix needed |
|---|---|---|---|---:|---|---|
| Guest | Protected REST routes | 401/403 | Important protected routes returned 401 | Pass | Low | None |
| Customer | Customer portal capability | Allowed | `customer_access=true` | Pass | Low | None |
| Customer | Courier/admin capability | Blocked | `courier_access=false`, `admin_access=false` | Pass | Low | None |
| Courier | Courier portal capability | Allowed | `courier_access=true` | Pass | Low | None |
| Courier | Customer/admin capability | Blocked | `customer_access=false`, `admin_access=false` | Pass | Low | None |
| Admin | All portals/admin | Allowed | `customer_access=true`, `courier_access=true`, `admin_access=true` | Pass | Low | None |

Authenticated browser route checks were not completed because this report avoided creating or logging in test sessions. Capability functions were verified read-only through WP runtime.

## 7. REST Route Checks

Registered namespace: `courierbid/v1`.

Important registered routes include:

- `GET /health`
- `GET /me`
- `GET /admin/summary`
- `GET /admin/payout-readiness`
- `GET /admin/disputes`
- `POST /admin/refunds/{id}/process`
- `POST /admin/jobs/{id}/approve-completion`
- `POST /admin/jobs/{id}/release-payout`
- Public stats/FAQ/testimonial/verification/live bids/quote routes
- `GET|POST /jobs`
- `GET /jobs/feed`
- `GET|POST|PUT|PATCH|DELETE /jobs/{id}`
- Bid list/create/update/withdraw/accept routes
- Checkout/payment-intent routes
- Pickup/delivery/proof routes
- Proof file route
- Completion/dispute routes
- Courier profile/payouts/deliveries/documents routes
- Admin courier verification and dispute resolution routes
- `GET /integrations/status`
- `POST /webhooks/stripe`

Guest permission checks:

| Endpoint | Method | Role | Expected status | Actual status | Permission check | Notes |
|---|---|---|---:|---:|---|---|
| `/health` | GET | Guest | 200 | 200 | Public allowed | Pass |
| `/public/stats` | GET | Guest | 200 | 200 | Public allowed | Pass |
| `/me` | GET | Guest | 401 | 401 | Login required | Pass |
| `/jobs` | GET | Guest | 401 | 401 | Login required | Pass |
| `/jobs` | POST | Guest | 401 | 401 | Customer required | Pass |
| `/jobs/feed` | GET | Guest | 401 | 401 | Courier required | Pass |
| `/jobs/999999/bids` | POST | Guest | 401 | 401 | Courier required | Pass |
| `/jobs/999999/bids/999999/accept` | POST | Guest | 401 | 401 | Customer required | Pass |
| `/jobs/999999/payment-intent` | POST | Guest | 401 | 401 | Customer required | Pass |
| `/jobs/999999/proof/pickup` | POST | Guest | 401 | 401 | Courier required | Pass |
| `/jobs/999999/dispute` | POST | Guest | 401 | 401 | Customer required | Pass |
| `/admin/summary` | GET | Guest | 401 | 401 | Admin required | Pass |
| `/admin/payout-readiness` | GET | Guest | 401 | 401 | Payout/admin required | Pass |
| `/admin/refunds/999999/process` | POST | Guest | 401 | 401 | Refund/admin required | Pass |
| `/admin/jobs/999999/release-payout` | POST | Guest | 401 | 401 | Payout/admin required | Pass; route remains gated |

## 8. End-To-End Flow Test

No new test users, jobs, bids, payments, proofs, disputes, refunds, payouts, or audit rows were created in this pass. The local database already contains seeded marketplace rows, but those rows have integrity issues and are not safe for a trusted full E2E result.

| Step | Expected | Actual | Pass/Fail | Endpoint/UI | State before | State after | Audit log | Risk |
|---|---|---|---:|---|---|---|---|---|
| Customer login/register | Customer session | Not executed | Not run | UI/auth | N/A | N/A | N/A | Needs browser test accounts |
| Create/post delivery job | Valid job row | Not executed | Not run | `/jobs` | N/A | N/A | N/A | Avoided DB mutation |
| Courier feed | Approved courier sees eligible jobs | Capability/route exists; data not trusted | Partial | `/jobs/feed` | Existing data inconsistent | N/A | N/A | Needs clean fixtures |
| Unverified courier cannot bid | Blocked | Code/permission model present; not E2E executed | Partial | `/jobs/{id}/bids` | N/A | N/A | N/A | Needs clean fixtures |
| Approved courier places bid | Bid row/audit | Not executed | Not run | `/jobs/{id}/bids` | N/A | N/A | N/A | Avoided DB mutation |
| Customer accepts bid | One accepted bid | Existing DB has no multi-accepted jobs | Partial | accept bid routes | Seeded data | N/A | `bid_accepted=8` | Data refs invalid |
| Payment intent | Server-calculated intent | Code present; existing audit count `8` | Partial | payment intent routes | Seeded data | N/A | `payment_intent_created=8` | Needs Stripe test keys/webhook |
| Webhook success | Server/webhook transition | Existing audit count `2` | Partial | `/webhooks/stripe` | Seeded data | N/A | `payment_succeeded=2` | Needs Stripe replay test |
| Proof upload | Payment-gated proof | Existing proofs invalid courier refs | Fail | proof routes | Seeded data | N/A | pickup/delivery audit counts 0 | Clean proof test needed |
| Completion | Completed after proof/approval | Existing completed/delivered proof mismatches | Fail | complete/admin approve | Seeded data | N/A | job_completed=0 | Clean flow needed |
| Dispute/refund | Payout blocks | Dispute/refund code and rows exist | Partial | dispute/refund routes | Seeded data | N/A | `refund_prepared=1`, `stripe_refund_created=1` | Needs clean flow |
| Payout readiness | Never releases live payout | Release route gated and returns disabled by code | Pass | admin release payout | N/A | N/A | `payout_blocked=2` | Keep disabled |

End-to-end result: not production-valid until run against clean seeded users/data and Stripe test webhook fixtures.

## 9. Stripe Test-Mode Checks

| Stripe check | Pass/Fail | Evidence | Risk | Fix needed before live |
|---|---:|---|---|---|
| Stripe keys hardcoded | Pass | Searches found no `sk_live`, `sk_test`, `pk_live`, or `whsec_` literals | Low | Keep secrets in config/env/options only |
| Test mode is clear | Pass | Payment/refund services refer to test-mode creation | Medium | Add explicit environment indicator in admin settings before live |
| PaymentIntent server-calculated | Pass | `CBM_Payments::create_payment_intent` uses fee snapshot and Stripe helper | Medium | E2E test with tampered frontend totals |
| Frontend totals ignored | Pass by code review | Server-side fee snapshot used | Medium | Add automated test |
| Webhook signature verification exists | Pass | Stripe webhook route/helper present | High | Replay Stripe signed test events |
| Payment success not frontend-only | Pass by code review | Webhook processing updates payment/job status | High | Replay success/failure/cancel events |
| Refund amount server-calculated | Pass by code review | Refund service uses payment/refund rows and amount pence | High | E2E refund with clean data |
| Refund admin-only | Pass | Guest process route returned 401 | Medium | Add admin/non-admin tests |
| Duplicate refunds blocked | Pass by code review | Existing `stripe_refund_id`/status guard returns conflict | Medium | Add automated test |
| Payout blocked after refund | Pass by code review | Refund service logs payout blocked and returns release disabled | High | E2E test with clean data |
| No Stripe secrets exposed | Pass in source search | No secret literals found | Medium | Browser/REST response scan with real config |

## 10. File And Proof Checks

| File area | Pass/Fail | Evidence | Risk | Fix needed |
|---|---:|---|---|---|
| Upload base directory | Pass | `/wordpress/wp-content/uploads` exists/readable/writable | Low | None |
| Private proof directory | Fail | `courierbid-private-proofs` missing | High | Create locked private directory and deny public web access |
| Private file directory | Fail | `courierbid-private` missing | High | Create locked private directory and deny public web access |
| Private file refs table | Missing | `wp_cbm_private_files` not present | High | Decide service-only vs table-backed private file registry |
| Proof table | Pass | `wp_cbm_proofs` exists with `proof_type`, file/signature/location fields | Medium | Replace raw `file_url` use with private references/signed access |
| Unauthorized proof access | Partial | REST proof file route requires login | High | Add ownership tests for customer/courier/admin |
| Raw private paths exposed | Not fully tested | Source uses proof/file services, but DB `file_url` exists | High | Browser/REST response scan with real proof fixtures |
| Verification docs protected | Partial | Courier docs table exists but private storage missing | High | Use private storage before enabling uploads |

## 11. Audit Log Checks

Audit table exists with 115 rows and no missing action/object rows.

| Action | Audit exists | Required fields present | Missing fields | Risk | Fix needed |
|---|---:|---:|---|---|---|
| Job created/published | Partial | Yes | `job_created=2`; publish-specific not verified | Medium | Add complete lifecycle tests |
| Bid placed | Missing in current data | Table fields present | `bid_placed=0` | High | Test bid placement on clean data |
| Bid accepted | Yes | Yes | `bid_accepted=8` | Medium | Validate object IDs after data cleanup |
| Other bids rejected/expired | Not verified | N/A | No count checked | Medium | Add query/test coverage |
| Payment intent created | Yes | Yes | `payment_intent_created=8` | Medium | Validate with clean Stripe test |
| Payment succeeded/failed | Partial | Yes | `payment_succeeded=2`, failure not checked | Medium | Replay success/failure/cancel webhook tests |
| Pickup proof uploaded | Missing current data | N/A | `pickup_confirmed=0` | High | Test proof upload after payment |
| Job picked up | Missing current data | N/A | `pickup_confirmed=0` | High | Test paid delivery state |
| Delivery proof uploaded | Missing current data | N/A | `delivery_confirmed=0` | High | Test delivery proof state |
| Job delivered | Missing current data | N/A | `delivery_confirmed=0` | High | Test delivery lifecycle |
| Job completed | Missing current data | N/A | `job_completed=0` | High | Test customer/admin completion |
| Dispute opened | Yes | Yes | `dispute_opened=4` | Medium | Validate with clean data |
| Dispute resolved | Missing current data | N/A | `dispute_resolved=0` | High | Test admin resolution |
| Refund prepared | Yes | Yes | `refund_prepared=1` | Medium | Validate clean dispute refund path |
| Test refund processed | Yes | Yes | `stripe_refund_created=1` | Medium | Validate duplicate blocking |
| Payout readiness checked | Yes | Yes | `payout_readiness_checked=6` | Medium | Validate clean completion path |
| Payout blocked | Yes | Yes | `payout_blocked=2` | Medium | Continue to keep release disabled |
| Admin state changes | Partial | Yes where logged | Missing full matrix | Medium | Add admin action test plan |

## 12. Frontend Smoke Test

| Page | Desktop | Tablet | Mobile | Console errors | Visual issue | Fix needed |
|---|---:|---:|---:|---|---|---|
| Homepage | Pass | Not separately checked | Pass at 375px | None observed | No overflow; Tailwind loaded; `.cb-*` present | None |
| Customer dashboard access | Not separately checked | Pass at 768px | Not separately checked | None observed | Protected access page renders | Authenticated portal smoke still needed |
| Courier dashboard access | Not separately checked | Pass at 768px | Not separately checked | None observed | Protected access page renders | Authenticated portal smoke still needed |
| Admin dashboard access | Pass at 1366px | Not separately checked | Not separately checked | None observed | Protected access page renders | Authenticated admin smoke still needed |
| Public pages set | Partial | Not all routes individually opened | Not all routes individually opened | Source/runtime checked | No broad issue found | Run full browser matrix in staging |

Checks confirmed:

- Tailwind loaded.
- `.cb-*` classes present.
- No horizontal overflow on checked routes.
- No visible rough labels on checked routes.
- No enabled visible danger buttons found on homepage.

## 13. Documentation Check

| Doc file | Root exists | Plugin copy exists | Theme copy exists | Notes |
|---|---:|---:|---:|---|
| `CourierBid_Project_Documentation.md` | Yes | Yes | Yes | Present |
| `IMPLEMENTATION_CHANGELOG.md` | Yes | Yes | Yes | Present |
| `MVP_LAUNCH_READINESS.md` | Yes | Yes | Yes | Present |
| `FIGMA_AUDIT_MATRIX.md` | Yes | Yes | Yes | Present |
| `TAILWIND_INTEGRATION.md` | Yes | Yes | Yes | Present |
| `SHADCN_BUTTON_AUDIT.md` | Yes | Yes | Yes | Present |
| `MUI_IMPLEMENTATION_AUDIT.md` | Yes | Yes | Yes | Present |
| `FULL_TEST_AND_DATABASE_REPORT.md` | Yes | Yes | Yes | Created by this pass |

## 14. Critical Blockers

1. Seeded/staging data has invalid marketplace references: 52 invalid job customers, 52 invalid bid couriers, 27 invalid proof couriers, and 10 invalid payout couriers.
2. Payment/job lifecycle data is inconsistent: 4 paid-or-later jobs have no payment row.
3. Delivery/proof lifecycle data is inconsistent: 6 delivered/completed jobs have no delivery proof.
4. Private proof/private file directories are missing.
5. Private file registry table is missing if the intended architecture requires `cbm_private_files`.
6. Full authenticated E2E was not production-valid because existing data is inconsistent and this pass avoided mutating data.

## 15. High-Priority Issues

- Reconcile courier profiles with real courier users; profile rows outnumber courier users.
- Add automated role/ownership tests for customer job visibility, courier feed/assignments, proof file access, and admin-only endpoints.
- Run signed Stripe webhook replay tests for success, failure, cancellation, and duplicate event idempotency.
- Run refund duplicate-processing and payout-blocking tests on clean fixtures.
- Harden proof/document storage before enabling real uploads.

## 16. Medium/Low-Priority Issues

- Add CI PHP syntax checks; local PHP CLI is unavailable.
- Document the actual proof table name (`cbm_proofs`) versus requested `cbm_delivery_proofs`.
- Document user/profile model versus requested `cbm_couriers` table.
- Add a full frontend route matrix with authenticated customer, courier, and admin sessions.
- Consider suppressing noisy SQLite `PRAGMA` errors in future audit scripts by relying on `DESCRIBE` only.

## 17. Launch Recommendation

Do not launch to production yet.

The codebase passes runtime/build/permission smoke checks and keeps dangerous finance/payout actions disabled, but the database state and private file readiness are not acceptable for launch. Clean fixture data, private storage setup, authenticated role E2E, Stripe webhook replay, proof access checks, and audit coverage verification are required before a launch candidate.

## 18. Next Actions

1. Create a clean staging seed with one customer, one approved courier, one unverified courier, and one admin.
2. Re-run the full E2E flow with mutations allowed only on staging fixtures.
3. Create secured private proof/document directories and verify public denial.
4. Decide whether `cbm_private_files` is required; if yes, add a non-destructive migration.
5. Reconcile or reset inconsistent local marketplace rows.
6. Add automated REST permission/ownership tests.
7. Replay Stripe signed webhook fixtures in test mode.
