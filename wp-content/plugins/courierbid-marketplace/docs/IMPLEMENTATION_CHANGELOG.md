# CourierBid Implementation Changelog

## UI/Figma Work

- Fresh Figma audit on 2026-05-30 re-read the latest Figma file `qoIi9DphJ3InELNBaALsEC` and found only one current page, `01 Cover`, with a single `Cover` frame. The broader public, auth, customer, courier, admin, payment/refund/proof/payout, component-library, and mobile frames from earlier planning are not exposed in the latest Figma metadata, so no runtime UI changes were made from this audit.
- Public homepage implemented from Figma with responsive hero, trust strip, service cards, FAQ, and public CTAs.
- Public subpages implemented: How it works, For customers, For couriers, Pricing, Trust & Safety, About, Contact, FAQ, Blog, Help, Terms, Privacy, Cookies, and SEO landing pages.
- Auth screens implemented for login, register, forgot password, and email verification with WordPress nonce/rate-limit handling.
- Customer portal implemented: dashboard, jobs list, job detail, bid comparison, post-job steps, checkout, payment states, tracking, proof, messages, invoices, disputes, support, reviews, profile, settings, address book, and payment methods.
- Courier portal implemented: dashboard, available jobs, bid shell, bids, deliveries, documents, earnings, profile, and live delivery/payout panels.
- Admin portal implemented: dashboard, jobs, couriers, verification queue, customers, bids, payments, payouts, refunds, disputes, and settings.
- Mobile/responsive styles, empty/loading/error/disabled states, and safe REST rendering were added.
- Latest Figma re-audit added safe public tracking, courier parity shells, and admin parity shells without enabling unsafe actions.
- Tailwind CSS v4 was added as a local theme build pipeline with Preflight disabled and compiled before `style.css`, preserving existing `.cb-*` styling.
- Controlled Tailwind migration enhanced selected buttons, cards, grids, containers, forms, and state panels while keeping `.cb-*` classes as the stable fallback.
- Final UI consistency QA cleaned up visible preview wording, confirmed mobile routes had no horizontal overflow, and kept disabled finance, payout, refund, proof, dispute, bid, contact, and admin actions locked.

## Backend MVP Stages

1. Stage 1: Marketplace state machine and safe customer bid acceptance.
2. Stage 2: Stripe PaymentIntent and checkout hardening in test mode.
3. Stage 3: Proof of pickup/delivery secure upload and payment-gated courier delivery workflow.
4. Stage 4: Payout readiness and Stripe Connect gating with payout release disabled.
5. Stage 5: Completion approval and dispute blocking.
6. Stage 6: Admin dispute resolution and refund preparation.
7. Stage 7: Stripe refund execution in test mode only.

## Files Most Frequently Changed

- Theme: `templates/front-page.html`, `inc/internal-pages.php`, `inc/customer-portal.php`, `inc/courier-portal.php`, `inc/admin-portal.php`, `assets/js/portal-live.js`, `style.css`, `theme.json`.
- Plugin: `class-cbm-rest-api.php`, `class-cbm-jobs.php`, `class-cbm-bids.php`, `class-cbm-delivery.php`, `class-cbm-payments.php`, `class-cbm-payouts.php`, `class-cbm-refunds.php`, `class-cbm-disputes.php`, `class-cbm-stripe.php`, `class-cbm-database.php`.
- Database: `001_initial_schema.sql`, `002_mvp_alignment.sql`, `003_refund_preparation.sql`.

## Current Safe Defaults

- Stripe remains test-mode only.
- Payout release and Stripe Connect transfers remain disabled.
- Admin destructive actions remain disabled.
- Private contact reveal remains blocked unless backend rules allow it.
- Frontend values are not trusted for money, payment, refund, or payout decisions.

## Latest Figma Audit Findings

- Files reviewed during the latest Figma audit included the main theme templates, portal renderers, shared CSS/Tailwind assets, key marketplace plugin services, and current documentation.
- The latest Figma file currently functions as a cover/developer-handoff title page rather than a complete implementation source.
- Existing WordPress screens remain broader than the latest visible Figma source, so future Figma-driven implementation needs restored page/frame coverage or node-specific URLs.
- No safe visual updates were implemented because there were no current runtime UI frames to compare.
