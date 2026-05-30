# CourierBid Marketplace (CBM) Plugin

## Purpose
This custom WordPress plugin provides the **marketplace logic** for CourierBid Marketplace:
- Customer-posted delivery jobs
- Courier bidding and bid acceptance
- Stripe Connect payment orchestration (foundation only in this phase)
- Proof of pickup/delivery and payout gating (foundation only in this phase)
- Admin monitoring, disputes, support, verification, SEO operations
- Audit logging for sensitive actions

This repo phase intentionally **does not build the full SaaS**.

## Phase 1 Features
Implemented in this phase:
1. Plugin bootstrap and activation/deactivation hooks.
2. Custom role + capability placeholders.
3. Custom database tables using additive `dbDelta()` migrations.
4. Admin menu page with placeholder subpages.
5. Admin dashboard view with simple cards (counts from DB when available).
6. REST API endpoints for health, current user, admin summary counts, customer jobs, courier feed, bids, delivery lifecycle, disputes, courier verification, integration status, and Stripe webhook signature boundary.
7. Shortcode placeholders plus a minimal `[courierbid_post_job]` form wired to REST.
8. MVP domain services for jobs, bids, courier readiness, permissions, money, state transitions, delivery proof, disputes, notifications, and integration boundaries.

Production Stripe charges, real file uploads, maps, email delivery, and the custom theme are still intentionally deferred.

## Folder Structure
```
wp-content/plugins/courierbid-marketplace/
- courierbid-marketplace.php
- README.md
- includes/
  - class-cbm-plugin.php
  - class-cbm-activator.php
  - class-cbm-deactivator.php
  - class-cbm-roles.php
  - class-cbm-capabilities.php
  - class-cbm-database.php
  - class-cbm-settings.php
  - class-cbm-state-machine.php
  - class-cbm-permissions.php
  - class-cbm-money.php
  - class-cbm-couriers.php
  - class-cbm-jobs.php
  - class-cbm-bids.php
  - class-cbm-delivery.php
  - class-cbm-disputes.php
  - class-cbm-stripe.php
  - class-cbm-notifications.php
  - class-cbm-integrations.php
  - class-cbm-admin.php
  - class-cbm-rest-api.php
  - class-cbm-audit-log.php
  - class-cbm-helpers.php
- admin/
  - views/
    - dashboard.php
    - settings.php
  - css/
    - admin.css
  - js/
    - admin.js
- public/
  - shortcodes/
    - class-cbm-shortcodes.php
- database/
  - migrations/
    - 001_initial_schema.sql
    - 002_mvp_alignment.sql
- assets/
  - index.html
```

## Roles Created
Custom roles (placeholders):
- `cbm_customer`
- `cbm_courier`
- `cbm_support_agent`
- `cbm_finance_admin`
- `cbm_verification_admin`
- `cbm_seo_admin`

Administrator (`administrator`) retains full access and is granted all CourierBid capabilities.

## Database Tables Created (Phase 1 Schema)
Tables (with `$wpdb->prefix` applied):
- `cbm_jobs`
- `cbm_job_items`
- `cbm_bids`
- `cbm_vehicles`
- `cbm_courier_documents`
- `cbm_tracking_events`
- `cbm_proofs`
- `cbm_payments`
- `cbm_payouts`
- `cbm_disputes`
- `cbm_messages`
- `cbm_reviews`
- `cbm_notifications`
- `cbm_audit_logs`
- `cbm_courier_profiles`
- `cbm_platform_settings`
- `cbm_webhook_events`
- `cbm_payment_methods`

All tables are created at activation time via `dbDelta()`.

## REST Endpoints (Phase 1)
Namespace: `courierbid/v1`

Public:
- `GET /wp-json/courierbid/v1/health`
- `POST /wp-json/courierbid/v1/webhooks/stripe` (requires configured webhook secret and valid signature)

Authenticated:
- `GET /wp-json/courierbid/v1/me`
- `GET /wp-json/courierbid/v1/jobs`
- `POST /wp-json/courierbid/v1/jobs`
- `GET /wp-json/courierbid/v1/jobs/{id}`
- `PATCH /wp-json/courierbid/v1/jobs/{id}`
- `DELETE /wp-json/courierbid/v1/jobs/{id}`
- `GET /wp-json/courierbid/v1/jobs/{id}/bids`
- `POST /wp-json/courierbid/v1/jobs/{id}/accept-bid`
- `POST /wp-json/courierbid/v1/jobs/{id}/dispute`

Courier:
- `GET /wp-json/courierbid/v1/courier/profile`
- `POST /wp-json/courierbid/v1/courier/documents`
- `GET /wp-json/courierbid/v1/jobs/feed`
- `POST /wp-json/courierbid/v1/jobs/{id}/bids`
- `PATCH /wp-json/courierbid/v1/jobs/{id}/bids/{bid_id}`
- `DELETE /wp-json/courierbid/v1/jobs/{id}/bids/{bid_id}`
- `POST /wp-json/courierbid/v1/jobs/{id}/confirm-pickup`
- `POST /wp-json/courierbid/v1/jobs/{id}/confirm-delivery`

Admin-only:
- `GET /wp-json/courierbid/v1/admin/summary`
- `PATCH /wp-json/courierbid/v1/admin/couriers/{id}/verification`
- `PATCH /wp-json/courierbid/v1/admin/disputes/{id}/resolve`
- `GET /wp-json/courierbid/v1/integrations/status`

## Shortcodes (Placeholders)
These shortcodes return safe HTML:
- `[courierbid_customer_dashboard]`
- `[courierbid_courier_dashboard]`
- `[courierbid_post_job]` (minimal REST-backed form for logged-in customers)
- `[courierbid_available_jobs]`
- `[courierbid_tracking]`

## What Is Not Built Yet
Not implemented yet (intentional):
- Production Stripe logic (PaymentIntents, transfers, payouts, refunds)
- Real private file upload integration (R2/S3 signed URLs)
- Maps/geofence provider integration
- Email/SMS/push notification sending
- Maps/tracking integrations
- SEO landing pages
- Custom `courierbid-theme`

## Next Development Steps (Safest)
1. Activate/reactivate the plugin to run migration `002_mvp_alignment.sql`.
2. Create test users for `cbm_customer` and `cbm_courier`.
3. Approve a courier via the admin verification endpoint or admin tooling.
4. Exercise job creation, courier bidding, bid acceptance, pickup, delivery proof, and dispute endpoints in test data.
5. Add real Stripe test-mode service calls only after the state machine and audit logs are verified.

