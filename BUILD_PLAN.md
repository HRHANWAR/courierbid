# CourierBid Marketplace Build Plan

This build plan translates the CourierBid marketplace requirements into a WordPress-first implementation roadmap. Business logic belongs in `wp-content/plugins/courierbid-marketplace`; presentation belongs in `wp-content/themes/courierbid-theme`.

## Phase 1: WordPress Foundation
**Goal:** Establish a safe WordPress Studio baseline.

**Deliverables**
- Confirm Studio site runs locally.
- Preserve `STUDIO.md` instructions.
- Keep WordPress core untouched.
- Confirm custom development happens only in `wp-content/plugins/` and `wp-content/themes/`.

**Acceptance Criteria**
- Site starts in WordPress Studio.
- Agents know to use `studio wp`.
- No changes are made to `wp-admin/`, `wp-includes/`, or Studio SQLite integration files.

**Risks / Notes**
- Studio uses SQLite locally; migrations must avoid unsupported SQL features.

## Phase 2: Custom Plugin Setup
**Goal:** Build the foundation of `courierbid-marketplace`.

**Deliverables**
- Main plugin file, activation/deactivation hooks, constants, includes, admin/public/rest/database folders.
- Role and capability registration.
- Initial custom tables via `dbDelta()`.
- REST health endpoint.
- Audit log helper.

**Acceptance Criteria**
- Plugin activates without fatal errors.
- Custom tables are created.
- Admin can see a CourierBid menu.
- `GET /wp-json/courierbid/v1/health` returns success.

**Risks / Notes**
- Do not build Stripe production logic in this phase.
- Deactivation must not delete roles or tables.

## Phase 3: Custom Theme Setup
**Goal:** Create `courierbid-theme` for public UI and portal presentation.

**Deliverables**
- Block theme scaffold with `theme.json`.
- Basic templates for public pages and portal shell.
- Design tokens aligned with Figma.
- Template parts for headers, footers, cards, and portal layout.

**Acceptance Criteria**
- Theme activates without errors.
- Public pages render with accessible, responsive layouts.
- Theme does not contain marketplace business logic.

**Risks / Notes**
- Theme must consume plugin data; it must not own job, bid, payment, or payout rules.

## Phase 4: User Roles
**Goal:** Implement role and capability model for customers, couriers, and admin functions.

**Deliverables**
- Roles: `cbm_customer`, `cbm_courier`, `cbm_support_agent`, `cbm_finance_admin`, `cbm_verification_admin`, `cbm_seo_admin`.
- Capabilities for portals, jobs, bids, customers, couriers, verification, payments, payouts, disputes, support, reviews, SEO, reports, audit logs, and settings.
- Administrator receives all CourierBid capabilities.

**Acceptance Criteria**
- Each role has only appropriate capabilities.
- Admin screens and REST routes enforce capabilities.
- Role checks are covered by manual or automated tests.

**Risks / Notes**
- Add a `cbm_super_admin` only if WordPress administrator is not enough.

## Phase 5: Database Tables
**Goal:** Create durable custom tables for high-volume marketplace data.

**Deliverables**
- Tables for jobs, job items, bids, vehicles, courier documents, tracking events, proofs, payments, payouts, disputes, messages, reviews, notifications, audit logs.
- Add future migration for platform settings, webhook events, courier profiles/Stripe readiness, and money fields in minor units if needed.
- Indexes on customer, courier, job, status, timestamps, and audit object references.

**Acceptance Criteria**
- Tables are created through versioned migrations.
- No high-volume marketplace data depends only on post meta.
- Queries use prepared SQL and explicit validation.

**Risks / Notes**
- Money values should be standardized before Stripe integration.

## Phase 6: Customer Job Posting
**Goal:** Let customers create delivery jobs safely.

**Deliverables**
- REST endpoints for job draft/create/update/cancel/list/detail.
- Server-side validation for addresses, item details, timing, bidding duration, and service area.
- Shortcode/block placeholder upgraded into minimal job-posting UI.
- Audit log on job creation and status changes.

**Acceptance Criteria**
- Customer can create a draft and submit an open job.
- Job cannot be submitted with invalid required data.
- Customer can only view/edit their own jobs unless admin.
- No payment or payout logic is added yet.

**Risks / Notes**
- Maps autocomplete can be stubbed initially but schema should support lat/lng.

## Phase 7: Courier Onboarding And Verification
**Goal:** Prepare couriers for safe marketplace access.

**Deliverables**
- Courier profile fields.
- Vehicle details.
- Verification document references.
- Admin review screens for courier applications.
- Approval/rejection actions with audit logs.
- Stripe Connect readiness placeholder.

**Acceptance Criteria**
- Couriers cannot bid until approved.
- Admin can approve/reject with a reason.
- Private document URLs are not publicly exposed.

**Risks / Notes**
- File storage should use private R2/S3 with signed URLs in a later integration phase.

## Phase 8: Bidding System
**Goal:** Implement core bid placement and bid comparison.

**Deliverables**
- Courier job feed endpoint.
- Bid create/edit/withdraw endpoints.
- Customer bid list endpoint.
- One active bid per courier per job.
- Job/bid status transition service.

**Acceptance Criteria**
- Approved courier can place one pending bid on an open job.
- Customer can view bids on their own job.
- Illegal state transitions are rejected server-side.
- Customer and courier contact details remain protected before acceptance/payment.

**Risks / Notes**
- Real-time updates can be polling first; WebSocket/live updates can come later.

## Phase 9: Stripe Connect
**Goal:** Add test-mode Stripe Connect payment authorization and payout foundation.

**Deliverables**
- Stripe configuration via environment/options, never hardcoded.
- Customer SetupIntent/payment method flow.
- Courier Express onboarding flow.
- PaymentIntent manual capture on bid acceptance.
- Webhook endpoint with signature verification and idempotency table.
- Payment, refund, dispute, payout status tracking.

**Acceptance Criteria**
- Stripe test mode can authorize a payment on bid acceptance.
- Amounts, platform fee, and courier payout are calculated server-side.
- Webhook signatures are verified.
- No payout can release before proof/completion/dispute checks.

**Risks / Notes**
- PaymentIntent manual capture expiry must be monitored.
- Production Stripe keys must never be committed.

## Phase 10: Tracking And Proof Uploads
**Goal:** Track pickup/delivery status and collect proof.

**Deliverables**
- Confirm pickup endpoint.
- Confirm delivery endpoint.
- Proof upload references.
- Tracking events table usage.
- Dispute window timer fields.
- Customer-facing status timeline data.

**Acceptance Criteria**
- Only the accepted courier can confirm pickup/delivery.
- Delivery proof is required before delivery completion.
- Proof files are permission protected.
- Delivery starts dispute window; payout remains blocked.

**Risks / Notes**
- GPS/geofence can start as advisory, then become stricter once maps integration is stable.

## Phase 11: Admin Backend
**Goal:** Give admins operational visibility and controls.

**Deliverables**
- Admin pages for jobs, bids, customers, couriers, verification, payments, payouts, disputes, support, reports, settings, and audit logs.
- Search, filters, status badges, detail drawers/pages.
- Capability-specific access for finance, verification, support, and SEO admins.

**Acceptance Criteria**
- Admins can monitor all critical marketplace entities.
- Sensitive actions require reason fields and audit logs.
- Finance-only data is restricted to finance/admin capabilities.

**Risks / Notes**
- Avoid building destructive admin actions until audit logging and permissions are mature.

## Phase 12: Disputes, Refunds, Payouts
**Goal:** Complete protected money movement after delivery.

**Deliverables**
- Customer dispute creation within configured window.
- Admin dispute resolution with release/refund/partial outcome.
- Stripe capture/refund/transfer logic in test mode.
- Payout gating service.
- Notifications for dispute and payout outcomes.

**Acceptance Criteria**
- Dispute blocks payout.
- Admin resolution is audit logged.
- Refund and payout values are server-calculated.
- Stripe webhooks keep local payment/payout state in sync.

**Risks / Notes**
- Partial refunds are complex with destination charges; consider separate charges and transfers for later advanced flows.

## Phase 13: SEO Landing Pages
**Goal:** Build public acquisition pages without leaking marketplace data.

**Deliverables**
- Public marketing pages.
- City/route/service landing templates.
- Schema markup, metadata, sitemap support via SEO plugin if chosen.
- Blog/news template support.

**Acceptance Criteria**
- Pages are indexable where appropriate.
- Private portal/admin/API routes are not indexed.
- Core Web Vitals and accessibility are acceptable on mobile.

**Risks / Notes**
- SEO content belongs in theme/CMS; marketplace workflows remain in plugin.

## Phase 14: Testing And Launch
**Goal:** Harden and validate the platform for controlled launch.

**Deliverables**
- Plugin activation/deactivation tests.
- Role and permission tests.
- REST route tests.
- Job/bid/payment/dispute lifecycle tests.
- Stripe test-mode scenarios.
- File upload privacy tests.
- Mobile responsive QA.
- Launch checklist for Cloudways, HTTPS, backups, monitoring, Stripe webhooks, email, and legal pages.

**Acceptance Criteria**
- End-to-end MVP flow passes in staging/test environment.
- No known IDOR, nonce, capability, or webhook signature gaps.
- Soft launch users can complete post ? bid ? accept ? deliver ? confirm ? payout.

**Risks / Notes**
- Do not launch production payments until test-mode flows, webhooks, refunds, disputes, and audit logging are proven.
