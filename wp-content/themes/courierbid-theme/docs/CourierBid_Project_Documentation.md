# CourierBid Project Documentation

## 1. Executive Summary

CourierBid is a WordPress-based courier bidding marketplace. Customers post delivery jobs, verified couriers bid, customers accept one bid, Stripe test-mode payment confirms the assignment, the assigned courier uploads private proof of pickup/delivery, customers or admins complete the job, disputes can block payout, and admins can prepare and process Stripe test-mode refunds.

Current status: the project is demo-ready and suitable for staging QA after critical blocker triage. It is not production-ready for public MVP launch because privacy shaping, private file production storage, Stripe/live-money configuration, and production UI cleanup remain outstanding.

Achieved work includes the public site, customer portal, courier portal, admin portal, mobile/responsive states, safe REST rendering, and Backend MVP Stages 1-7. Demo-safe flows include job posting, bid comparison, bid acceptance, test-mode checkout, proof upload, completion approval, disputes, refund preparation, test-mode refund processing, and payout readiness with release disabled.

Not production-ready: live Stripe mode, Stripe Connect transfers, payout release, destructive admin actions, public tracking lookup, evidence upload, public/private contact reveal beyond backend-approved states, and production private file storage.

Launch recommendation: run staging QA next. Do not launch public MVP until critical privacy, file, UI, and configuration blockers are fixed. MVP should launch with manual payouts before considering Stripe Connect payout release.

## 2. Figma Audit Summary

Figma source audited: `qoIi9DphJ3InELNBaALsEC`, node `0:1`.

Pages/screens found:

| Figma page | Screen groups found | WordPress status |
|---|---|---|
| 01 Cover | Cover | Documentation/reference only |
| 02 Design System | Typography, colours, spacing, badges, forms | Partially mapped in `style.css` and `theme.json` |
| 03 Components | Buttons, badges, cards, forms, FAQ, nav components | Partially mapped with PHP/CSS components |
| 04 Public Website | Homepage, subpages, legal, blog, help, auth, mobile variants | Mostly covered; tracking shell added |
| 05 Customer Portal | Dashboard, jobs, bid comparison, post-job, checkout, tracking, messages, invoices, disputes, support, settings, mobile variants | Strong partial coverage |
| 06 Courier Portal | Dashboard, available jobs, bids, deliveries, proof, earnings, documents, Stripe onboarding, vehicles, map, settings, mobile variants | Partial; safe missing-screen shells added |
| 07 Admin Backend | Dashboard, jobs, bids, users, verification, finance, disputes, audit, reports, SEO, risk, webhooks, notifications, email, fees, bans | Partial; safe read-only shells added |
| 08 Stripe Payment Flows | Checkout, processing, success/failure/cancelled, refund and payout states | Backend test-mode coverage; many detailed UI states remain shell/pending |
| 09 Tracking and Proof | Public tracking, customer tracking, proof review, messaging, notifications | Partial; public tracking shell added |
| 10 SEO Landing Pages | Service, courier jobs, city, route, blog/help pages | Mostly covered in internal pages |
| 11 Mobile Screens | 12 mobile summaries | Responsive coverage partial |
| 12 Developer Handoff | Architecture, tokens, routes, state machines, Stripe guide | Partially reflected in docs and code comments |

New changes implemented in this pass:

- Added safe public `/tracking/` and `/tracking/example/` design parity shells.
- Added read-only courier parity routes for messages, disputes, performance, settings, Stripe onboarding, payouts, jobs map, vehicles, and add vehicle.
- Added read-only admin parity routes for audit log, reports, analytics, risk flags, webhook log, notifications, SEO manager, refund manager, email templates, fee manager, user bans, and payout release confirmation.

Changes not implemented:

- Live tracking lookup, maps, notifications, messages, vehicle CRUD, audit log read endpoint, reports, SEO manager writes, email template writes, fee manager writes, bans, evidence upload, live payout release, and Stripe Connect transfers. These require backend ownership, capability, audit, and privacy hardening first.

## 3. WordPress Implementation Summary

Public site work:

- Homepage and public subpages implemented in the custom theme.
- Internal routes cover how it works, customers, couriers, pricing, trust and safety, about, contact, FAQ, blog, help, terms, privacy, cookies, auth, and SEO landing pages.
- Public tracking shell added as disabled/read-only parity.

Customer portal work:

- Dashboard, My Jobs, job detail, bid comparison, accept-bid confirmation, seven-step post-job UI, checkout states, tracking, proof, messages, invoices, disputes, support, reviews, profile, settings, address book, and payment methods are represented.
- Live panels use REST data where safe and insert values with text APIs.

Courier portal work:

- Dashboard, available jobs, job detail/place-bid shell, bids, deliveries, documents, earnings, profile, and live delivery/payout panels exist.
- New safe shells cover Figma parity gaps for messages, disputes, performance, settings, Stripe onboarding, payouts, map view, and vehicles.

Admin portal work:

- Admin dashboard, marketplace overview, courier management, verification queue, customers, bids, disputes/refunds, payments/payouts, and settings exist.
- New safe shells cover audit log, reports, analytics, risk flags, webhook log, notifications, SEO, refund manager, email templates, fee manager, user bans, and payout release confirmation.

CSS/design system work:

- `style.css` defines CourierBid tokens and Figma handoff aliases.
- Reusable classes include `.cb-container`, `.cb-section`, `.cb-card`, `.cb-button`, `.cb-badge`, `.cb-status-pill`, `.cb-empty-state`, `.cb-dashboard-shell`, `.cb-dashboard-grid`, `.cb-route-card`, `.cb-job-card`, `.cb-bid-card`, `.cb-comparison-grid`, `.cb-admin-table`, and `.cb-admin-panel`.

JS/REST rendering:

- `portal-live.js` uses DOM creation and `textContent`; no raw REST HTML injection is used.
- Client controls reflect backend flags but do not act as security controls.

Mobile/responsive work:

- Mobile variants and responsive portal layout exist, with some mobile parity gaps still pending.

## 4. Backend MVP Stages Completed

| Stage | Objective | Key files | Routes/endpoints | State/audit | Live status | Disabled/risk |
|---|---|---|---|---|---|---|
| 1 | Safe bid acceptance/state machine | `class-cbm-jobs.php`, `class-cbm-bids.php`, `class-cbm-rest-api.php` | Bid acceptance routes | `bid_accepted`, payment row prepared | Safe acceptance to awaiting payment | No live payout |
| 2 | Stripe PaymentIntent checkout hardening | `class-cbm-payments.php`, `class-cbm-stripe.php` | Payment intent, checkout, webhook | `payment_intent_created`, `payment_succeeded` | Stripe test-mode payments | Live mode disabled |
| 3 | Proof upload and delivery workflow | `class-cbm-delivery.php`, `class-cbm-private-files.php` | Proof pickup/delivery, proof access | Proof/job transition logs | Payment-gated proof upload | Production storage hardening pending |
| 4 | Payout readiness/Connect gating | `class-cbm-payouts.php`, courier profile helpers | Admin readiness, courier payouts, release gate | `payout_readiness_checked`, `payout_blocked` | Readiness only | Release always disabled |
| 5 | Completion and dispute blocking | `class-cbm-delivery.php`, `class-cbm-disputes.php` | Customer complete, admin complete, dispute open/list | completion/dispute logs | Completion and dispute block logic | No refund execution then |
| 6 | Dispute resolution/refund prep | `class-cbm-disputes.php`, `class-cbm-refunds.php` | Admin dispute resolve | `dispute_resolution_started`, `refund_prepared` | Refund prep records | No live refund then |
| 7 | Stripe refund execution test-mode | `class-cbm-refunds.php`, `class-cbm-stripe.php`, REST | `POST /admin/refunds/{id}/process` | refund process/success/failure and payout block logs | Test-mode refunds | Live refunds and payout release disabled |

## 5. Endpoint Documentation

| Endpoint | Method | Role | Purpose | Permission check | State change | Audit log | Status |
|---|---|---|---|---|---|---|---|
| `/courierbid/v1/health` | GET | Public | Health | Public | None | No | Live |
| `/courierbid/v1/jobs` | GET/POST | Customer/Admin | List/create jobs | Customer/admin service checks | draft/published | `job_created` | Live |
| `/courierbid/v1/jobs/{id}` | GET | Owner/Admin/allowed | Job detail | Ownership/capability | None | No | Live |
| `/courierbid/v1/jobs/feed` | GET | Courier | Available jobs | Courier portal | None | No | Live, privacy shaping needed |
| `/courierbid/v1/jobs/{id}/bids` | GET/POST | Customer/Courier | Bid list/place bid | Owner/courier verified | pending bid | `bid_created` | Live |
| `/courierbid/v1/jobs/{id}/bids/{bid_id}/accept` | POST | Customer | Accept bid | Job owner | awaiting_payment | `bid_accepted` | Live |
| `/courierbid/v1/jobs/{id}/payment-intent` | POST | Customer | PaymentIntent | Job owner/payment state | payment row intent | `payment_intent_created` | Test-mode |
| `/courierbid/v1/webhooks/stripe` | POST | Stripe | Webhook | Signature verification | paid/failed/cancelled | payment logs | Test-mode |
| `/courierbid/v1/jobs/{id}/proof/pickup` | POST | Assigned courier | Pickup proof | Assigned + paid | picked_up | proof logs | Live |
| `/courierbid/v1/jobs/{id}/proof/delivery` | POST | Assigned courier | Delivery proof | Assigned + paid | delivered | proof logs | Live |
| `/courierbid/v1/jobs/{id}/proofs` | GET | Owner/Admin/assigned | Proof list | Ownership/capability | None | No | Live |
| `/courierbid/v1/courier/deliveries` | GET | Courier | Assigned deliveries | Courier | None | No | Live |
| `/courierbid/v1/jobs/{id}/complete` | POST | Customer | Confirm completion | Owner/preconditions | completed | completion log | Live |
| `/courierbid/v1/admin/jobs/{id}/approve-completion` | POST | Admin | Approve completion | Admin capability/reason | completed | completion log | Live |
| `/courierbid/v1/jobs/{id}/disputes` | POST | Customer/Courier/Admin | Open dispute | Ownership/capability | disputed | dispute/payout block | Live |
| `/courierbid/v1/admin/disputes` | GET | Admin | List disputes | Dispute admin | None | No | Live |
| `/courierbid/v1/admin/disputes/{id}/resolve` | POST | Admin | Resolve dispute/refund prep | Dispute admin/reason | resolved/closed/escalated/refund prep | dispute/refund logs | Live |
| `/courierbid/v1/admin/refunds/{id}/process` | POST | Admin | Process test refund | Payment/dispute admin | refund processed/failed | refund/payout logs | Test-mode |
| `/courierbid/v1/admin/payout-readiness` | GET | Admin | Payout readiness | Payout admin | None | readiness log | Live read-only |
| `/courierbid/v1/admin/jobs/{id}/release-payout` | POST | Admin | Release gate | Payout admin | blocked/no release | payout blocked | Disabled |
| `/courierbid/v1/admin/summary` | GET | Admin | Dashboard counts | Admin | None | No | Live |

## 6. State-Machine Documentation

Job states: `draft`, `published`, `bidding`, `bid_accepted`, `awaiting_payment`, `paid`, `assigned`, `pickup_pending`, `picked_up`, `in_transit`, `delivered`, `completed`, `disputed`, `cancelled`, `refunded`.

Bid states: `pending`, `accepted`, `rejected`, `expired`, `withdrawn`.

Payment states: `requires_payment`, `processing`, `paid`, `failed`, `cancelled`, `refunded`, `disputed`.

Payout states: `not_ready`, `pending_proof`, `pending_approval`, `ready`, `paid`, `blocked`, `disputed`, `failed`.

Dispute/refund states: `open`, `under_review`, `awaiting_evidence`, `resolved`, `closed`, `escalated`, `refund_required`, `refund_review`, `refund_ready`, `refund_processed_manual`, `refund_failed`.

## 7. Security Documentation

- Customers can create/read their own jobs and view bids only on owned jobs.
- Couriers must be approved before bidding and can only mutate their own bids/deliveries.
- Admin routes are capability-gated.
- Private proof access is permission checked, but production storage must be moved outside web root or to private object storage.
- Stripe secrets come from constants/environment and require test prefixes for test-mode calls.
- Stripe webhooks verify signatures and record event IDs for idempotency.
- Money totals for payment, refund, and payout readiness are calculated server-side.
- Disabled buttons are UX only; backend services enforce security.
- Audit logs cover sensitive marketplace actions, but a read-only admin audit viewer/export remains pending.

## 8. Stripe/Payment Documentation

Current Stripe status: test-mode only.

Required configuration: `CBM_STRIPE_SECRET_KEY`, `CBM_STRIPE_PUBLISHABLE_KEY`, `CBM_STRIPE_WEBHOOK_SECRET`.

PaymentIntent behaviour: created server-side from accepted bid fee snapshot. Frontend receives publishable key/client secret only.

Webhook behaviour: signature verified; matching metadata and amount required before local paid state.

Refund behaviour: admin-only, linked to prepared refund record, server-side amount revalidated, Stripe test-mode refund created, duplicate processed refunds blocked, payout remains blocked.

Payout readiness: checks payment, proof, completion, disputes, refunds, courier assignment, and Connect readiness. Payout release and transfers remain disabled.

## 9. File/Document Storage Documentation

Proof uploads use `CBM_Private_Files` and `cbm-private://` references. Upload validation includes image MIME/size checks on the secure upload path. Raw private paths are not intended to be returned.

Production limitation: local storage is under `wp-content/courierbid-private` with `.htaccess`; this is not sufficient for every production host/CDN. Move private files outside web root or use S3/R2 private buckets with signed, permission-checked access.

Verification documents remain private in principle, but server-managed upload hardening is still required.

## 10. Launch Readiness

Demo readiness: yes, with test-mode/manual-payout framing.

Staging QA readiness: yes after blocker triage and QA scripts.

MVP with manual payouts: not ready until privacy shaping, private-file hardening, production UI cleanup, and configuration are complete.

MVP with Stripe Connect payouts: not ready. Transfers, reconciliation, idempotency, webhook handling, and payout admin operations must still be built.

Production blockers:

- Full addresses in courier/open job responses before acceptance/payment.
- Stripe operational IDs visible in non-admin payloads.
- Production private file storage unresolved.
- Legacy client-supplied private references need removal.
- Mock/example UI must not appear as live data.
- Webhook replay/failure hardening and duplicate race protection need tests.

## 11. QA Table

| Area | Desktop | Tablet | Mobile | Role permissions | REST/data state | Result | Notes |
|---|---|---|---|---|---|---|---|
| Public website | Covered by implemented templates | Responsive CSS present | Mobile public frames partially mapped | Public | Static/live public stats | Pass with caveats | Demo/example labels need production cleanup |
| Public tracking shell | Render verified | Responsive classes reused | Shell only | Public | No live lookup | Pass | Public tracking remains disabled |
| Customer portal | Implemented | Responsive portal shell | Multiple mobile variants partially mapped | Customer-only | Live panels where safe | Pass with caveats | Messaging/reviews/support still placeholders |
| Courier portal | Implemented plus new shells | Responsive portal shell | Key mobile variants represented | Courier-only | Live delivery/payout panels where safe | Pass with caveats | New screens are disabled shells |
| Admin portal | Implemented plus new shells | Responsive portal shell | Admin mobile alert concept partial | Admin-only | Summary/dispute/payment/payout routes where safe | Pass with caveats | Operational screens are read-only shells |
| Payment/refund | Test-mode checkout/refunds | N/A | Mobile states partial | Customer/Admin | Stripe test-mode only | Pass with caveats | Live mode disabled |
| Payouts | Readiness only | N/A | Courier payout shell | Admin/Courier scoped | No release/transfer | Pass | Payout release remains disabled |
| Private files | Proof access gated | N/A | N/A | Owner/assigned/admin | Private references | Needs hardening | Production storage unresolved |
| JS syntax | Checked | N/A | N/A | N/A | `node --check` | Pass | No syntax errors |
| WordPress runtime | Checked | N/A | N/A | N/A | REST health 200 | Pass | Studio site online |

## 12. Developer Handoff Tickets

### Ticket: Final Figma Polish
Area: Theme UI. Priority: High. Current status: Partial. Problem: Figma parity gaps remain across mobile, admin, courier, and operational states. Files likely involved: theme PHP/CSS/JS. Backend requirements: none for visual shells. Frontend requirements: remove demo labels from production. Security requirements: no private data. Acceptance criteria: production mode shows no fake data as real. Testing notes: desktop/tablet/mobile review.

### Ticket: Role-Based Live Test Accounts
Area: QA. Priority: High. Current status: Needed. Problem: Customer/courier/admin flows need repeatable role tests. Files likely involved: test scripts/docs. Backend requirements: seeded users. Frontend requirements: route walkthroughs. Security requirements: IDOR denial. Acceptance criteria: role matrix passes.

### Ticket: End-to-End QA
Area: QA. Priority: High. Current status: Needed. Problem: Full lifecycle needs scripted checks. Acceptance criteria: job-to-refund/manual-payout readiness flow passes.

### Ticket: Stripe Production Readiness
Area: Payments. Priority: Critical before live money. Current status: Test-mode only. Backend requirements: live-mode gating, capture model, webhook replay tolerance, failure handling. Security: no secrets in frontend. Acceptance criteria: Stripe test suite passes before live credentials.

### Ticket: Stripe Connect Onboarding
Area: Payouts. Priority: High before Connect payout MVP. Current status: Read-only fields. Backend requirements: account links, onboarding refresh/return, capability sync. Acceptance criteria: courier readiness verified without exposing secrets.

### Ticket: Real Payout Release
Area: Finance. Priority: High after manual MVP. Current status: Disabled. Backend requirements: transfer creation, idempotency, audit reason, dispute/refund blocking, reconciliation. Acceptance criteria: no payout before proof/completion/no-dispute/no-refund.

### Ticket: Evidence Upload
Area: Disputes/files. Priority: Medium. Current status: Disabled. Backend requirements: private storage records and signed access. Acceptance criteria: only eligible parties can upload/read.

### Ticket: Admin Audit Log Viewer
Area: Admin. Priority: Medium. Current status: Shell only. Backend requirements: read endpoint with redaction. Acceptance criteria: admins can review audit without secrets/private paths.

### Ticket: Email Notifications
Area: Notifications. Priority: Medium. Current status: Shell only. Backend requirements: provider integration, templates, preferences, bounce handling. Acceptance criteria: transactional notifications sent safely.

### Ticket: Dashboard Aggregate Endpoints
Area: Reporting. Priority: Medium. Current status: Count summaries only. Backend requirements: role-scoped aggregate endpoints. Acceptance criteria: dashboards show server data only.

### Ticket: Production Private File Storage
Area: Files/security. Priority: Critical. Current status: Local storage. Backend requirements: outside-webroot or object storage signed URLs. Acceptance criteria: no direct URL access to proofs/documents.

### Ticket: Performance/Security Review
Area: Launch. Priority: High. Current status: Needed. Acceptance criteria: REST permissions, rate limits, SQL prep, escaping, and privacy shaping pass review.

### Ticket: Deployment/Rollback Plan
Area: Ops. Priority: High. Current status: Needed. Acceptance criteria: backups, migrations, rollback, monitoring, and error logs tested.
