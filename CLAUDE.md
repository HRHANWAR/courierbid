# CourierBid Marketplace Platform

## Project Overview
CourierBid Marketplace is a WordPress-based courier bidding SaaS marketplace. Customers post courier, parcel, freight, pallet, same-day, next-day, and multi-drop delivery jobs. Verified couriers browse open jobs, bid for the work, complete pickup and delivery, upload proof, and receive payouts after completion checks pass.

The platform earns commission on completed jobs. Admin teams monitor customers, couriers, jobs, bids, payments, payouts, disputes, support, verification, SEO, and audit logs.

## Product Rules
- Customers post delivery jobs once and receive competing courier bids.
- Couriers must be verified before they can bid or receive payouts.
- Customers compare bids by price, ETA, courier rating, and suitability.
- Contact details must not be fully revealed before bid acceptance and payment.
- Payment totals, platform fees, courier payout amounts, refunds, and dispute outcomes must be calculated server-side.
- Courier payout must never be released before proof of delivery and job completion.
- Customer confirmation or admin approval is required before payout release.
- Sensitive actions must be audit logged, including payment, payout, refund, dispute, verification, suspension, and settings changes.

## Technology Stack
- WordPress as the main application platform.
- WordPress Studio for local development. Follow `STUDIO.md`; use `studio wp`, not bare `wp`.
- Cloudways is the planned production host.
- Custom plugin: `wp-content/plugins/courierbid-marketplace`.
- Custom theme: `wp-content/themes/courierbid-theme`.
- WordPress REST API for portal actions.
- Custom database tables for high-volume marketplace data.
- Stripe Connect for marketplace payments and courier payouts.
- Cloudflare R2 or AWS S3 for secure proof/document uploads later.
- Google Maps or Mapbox for address, route, distance, ETA, and tracking features later.
- Rank Math or Yoast may support SEO later, but marketplace logic must remain custom.
- Figma is the source for UI/UX, design tokens, mockups, components, prototypes, and developer handoff.
- Cursor and Claude are used for planning, architecture, implementation prompts, and code review.

## Architecture Rules
- Marketplace business logic belongs in `wp-content/plugins/courierbid-marketplace`.
- Public UI and portal presentation belong in `wp-content/themes/courierbid-theme`.
- Do not put jobs, bids, payments, payouts, disputes, verification, audit, or Stripe logic in the theme.
- Use WordPress users for accounts and custom roles/capabilities for permissions.
- Use custom database tables for jobs, bids, payments, payouts, tracking events, disputes, messages, reviews, notifications, and audit logs.
- Do not rely only on WordPress posts/post meta for high-volume marketplace data.
- REST endpoints must enforce authentication, ownership, role checks, and capability checks.
- Keep integrations behind clear service classes so Stripe, maps, storage, and notifications can be tested and replaced safely.

## WordPress Coding Rules
- Never edit WordPress core files in `wp-admin/`, `wp-includes/`, or bundled default themes/plugins.
- Extend WordPress through plugins, hooks, filters, REST routes, shortcodes, blocks, and templates.
- Use WordPress coding standards for PHP, escaping, sanitization, naming, and documentation.
- Use `$wpdb->prepare()` for dynamic queries.
- Use `dbDelta()` for table creation and safe schema updates.
- Use nonces for browser-submitted forms and actions.
- Use `current_user_can()` and explicit capability checks for all sensitive actions.
- Use `register_rest_route()` with a real `permission_callback` for every custom REST route.
- Escape output using the correct function: `esc_html()`, `esc_attr()`, `esc_url()`, or `wp_kses()`.
- Sanitize input using the correct function: `sanitize_text_field()`, `absint()`, `sanitize_email()`, `wp_kses_post()`, or stricter validation where appropriate.

## Stripe Connect Rules
- Use Stripe Connect Express accounts for couriers unless a later architecture decision changes this.
- MVP payment model: destination charges with PaymentIntents and manual capture.
- Future model: separate charges and transfers may be introduced for enterprise billing, multi-courier jobs, or more flexible payout timing.
- Create and confirm PaymentIntents server-side only.
- Never trust frontend totals, bid amounts, commission, platform fee, courier payout, refund, or transfer values.
- Store Stripe object IDs, not secrets.
- Use idempotency keys for Stripe writes.
- Verify all Stripe webhook signatures.
- Store webhook event IDs and process webhooks idempotently.
- Never release courier payout before proof of delivery, completion, and dispute checks.
- Handle refunds, partial refunds, chargebacks, and disputes with audit logs and admin visibility.
- Do not hardcode Stripe secret keys, webhook secrets, or production credentials.

## Database Rules
- Use custom tables for marketplace entities that will grow quickly.
- Maintain explicit schema versions and non-destructive migrations.
- Add useful indexes for IDs, statuses, timestamps, job/customer/courier relationships, and audit object lookups.
- Prefer integer minor currency units for Stripe-facing money in future payment logic, or consistently convert with strict server-side helpers if decimal columns already exist.
- Avoid destructive migrations unless the user explicitly approves them.
- In WordPress Studio, remember the local database uses SQLite integration; avoid MySQL-only features that Studio cannot emulate safely.

## Security Rules
- Enforce role-based access and ownership checks on every private resource.
- Avoid IDOR: users must not access jobs, bids, proofs, documents, payments, or disputes they do not own or administer.
- Rate-limit sensitive actions where practical: auth, bid placement, file uploads, payment actions, and dispute actions.
- Store courier verification documents and proof files privately; expose them only through permission-checked, short-lived signed URLs later.
- Do not expose private courier documents, proof file URLs, Stripe IDs, or internal notes through public endpoints.
- Protect customer/courier contact details before bid acceptance and payment.
- Log all sensitive admin/system actions in append-only audit logs.
- Keep GDPR/data privacy in mind: data minimization, retention, export/delete workflows, and private document handling.

## Figma Handoff Rules
- Figma defines the design system, tokens, components, screen states, responsive behavior, and developer notes.
- Components should map cleanly to theme components, block patterns, template parts, or shortcode/block output.
- Figma notes should identify dynamic data, API source, user role visibility, empty/loading/error states, and permission constraints.
- Use design tokens rather than hardcoded visual values where possible.
- Public marketing pages and portals must preserve accessibility: keyboard navigation, visible focus, sufficient contrast, and usable mobile layouts.

## Cursor Development Rules
- Inspect relevant files before editing.
- Keep changes small, focused, and reversible.
- Do not edit WordPress core, default themes, vendor code, generated files, or secrets.
- Ask before destructive changes, schema resets, mass renames, deletes, or irreversible operations.
- Use the plugin for business logic and the theme for presentation.
- After each task, explain the files changed and how to test the result.
- Only create commits when explicitly requested.

## MVP Priorities
1. Plugin foundation: roles, capabilities, custom tables, admin menu, REST health, audit logging.
2. Customer job posting: address, item, timing, validation, draft/open statuses.
3. Courier onboarding and verification: profile, documents, admin review, Stripe readiness placeholders.
4. Courier job feed and bidding: place/edit/withdraw bids, bid state machine.
5. Customer bid comparison and acceptance: server-side fee snapshot and Stripe test-mode payment authorization.
6. Proof of pickup and delivery: secure upload references, geofence/tracking placeholders, delivery state changes.
7. Disputes and payout gating: dispute window, admin resolution, no payout before completion.
8. Admin operations: jobs, bids, users, verification, payments, payouts, disputes, reports, audit logs.
9. Notifications, SEO pages, testing, security hardening, and launch readiness.
