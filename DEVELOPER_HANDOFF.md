# CourierBid Developer Handoff

Source: Figma node `23:12` (`12 Developer Handoff`).

This document captures the implementation guidance from the Figma handoff in terms that match the current WordPress project. It is documentation only; it does not make incomplete marketplace flows live.

## Architecture

- WordPress owns the application shell and routing.
- Marketplace business logic belongs in `wp-content/plugins/courierbid-marketplace`.
- Public and portal presentation belongs in `wp-content/themes/courierbid-theme`.
- New frontend code should use PHP templates/partials, CSS custom properties, and vanilla JavaScript.
- Do not add page builders, jQuery-dependent features, or new JavaScript frameworks for the current marketplace UI.

## Theme Tokens

The theme keeps its existing `--cb-*` tokens in `wp-content/themes/courierbid-theme/style.css` and now exposes Figma-compatible aliases:

- Brand: `--cb-primary`, `--cb-primary-dark`, `--cb-primary-hover`, `--cb-primary-light`.
- Status: `--cb-success`, `--cb-success-bg`, `--cb-warning`, `--cb-warning-bg`, `--cb-danger`, `--cb-danger-bg`, `--cb-info`, `--cb-info-bg`.
- Surfaces/text: `--cb-bg`, `--cb-surface`, `--cb-border`, `--cb-text`, `--cb-text-2`, `--cb-text-muted`, `--cb-text-inv`.
- Spacing: `--cb-space-1` through `--cb-space-16`.
- Radius: `--cb-r-sm`, `--cb-r-md`, `--cb-r-lg`, `--cb-r-xl`, `--cb-r-2xl`, `--cb-r-full`.
- Shadows: `--cb-shadow-xs`, `--cb-shadow-sm`, `--cb-shadow-md`, `--cb-shadow-lg`.

Use the existing `--cb-blue`, `--cb-navy`, `--cb-ink`, and related tokens in established CSS. Use the Figma aliases for new components when it improves handoff clarity.

## Naming And Frontend Structure

- Prefer flat component classes such as `.cb-card`, `.cb-button`, `.cb-badge`, `.cb-portal-card`, `.cb-job-card`, and `.cb-bid-card`.
- Use state classes such as `.is-active`, `.is-loading`, `.is-open`, `.is-disabled`, and `.is-example` for transient or data-driven state.
- Keep REST-rendered values inserted as text, not raw HTML.
- Keep demo/example content clearly labelled and never present it as live marketplace data.

## REST And Permissions

All custom routes should remain under `/wp-json/courierbid/v1/` with explicit `permission_callback` functions. Frontend disabled buttons are never security controls.

Customer route requirements:

- Customers can create and read only their own jobs.
- Customers can view bids only for jobs they own.
- Bid acceptance must be server-side validated, state-safe, ownership-checked, and audit logged.
- Checkout must use server-calculated totals and verified Stripe webhook state.

Courier route requirements:

- Couriers can view only safe open jobs before acceptance/payment.
- Couriers must be verified before bidding.
- Couriers can only view and mutate their own bids and assigned deliveries.
- Proof upload and delivery milestones must require assigned courier ownership, payment confirmation, and correct job state.

Admin route requirements:

- Admin routes require admin/finance/support/verification capabilities as appropriate.
- State-changing admin actions require nonce/capability checks, a reason where practical, and audit logging.
- Payment, payout, refund, verification, suspension, dispute, and destructive actions must not rely on UI-only controls.

## State Machines

Current MVP hardening should continue to use explicit state contracts.

Job states:

- `draft`
- `published`
- `bidding`
- `bid_accepted`
- `awaiting_payment`
- `paid`
- `assigned`
- `pickup_pending`
- `picked_up`
- `in_transit`
- `delivered`
- `completed`
- `disputed`
- `cancelled`
- `refunded`

Bid states:

- `pending`
- `accepted`
- `rejected`
- `expired`
- `withdrawn`

Payment states:

- `requires_payment`
- `processing`
- `paid`
- `failed`
- `cancelled`
- `refunded`
- `disputed`

Payout states:

- `not_ready`
- `pending_proof`
- `pending_approval`
- `ready`
- `paid`
- `blocked`
- `disputed`
- `failed`

## Safety Gates

- Do not release payout before payment confirmation, proof of delivery, completion confirmation or admin approval, dispute checks, and audit logging.
- Do not reveal full customer/courier contact details before accepted and paid booking rules are safely implemented.
- Do not expose Stripe secrets, webhook secrets, connected account secrets, private file paths, or internal admin notes to public/frontend routes.
- Store Stripe object IDs and status snapshots only.
- Verify Stripe webhook signatures before processing events.
- Process webhooks idempotently.
- Use idempotency keys for Stripe writes.

## Screen Specs

Customer portal:

- Dashboard uses customer-owned job stats and recent job/bid summaries.
- My Jobs uses filter/search, job cards/tables, loading, empty, and error states.
- Job detail and bid comparison must show safe courier labels, price, ETA, rating, vehicle, and status without private contact details.
- Tracking should stay limited until the paid/assigned delivery workflow is safe.

Courier portal:

- Dashboard shows verification status, available job preview, bids, active deliveries, and earnings placeholders.
- Available jobs must hide full addresses before accepted/paid booking.
- Place bid requires verified courier status and server-side validation.
- Proof upload requires secure private storage and state checks before going live.
- Earnings/payout views remain read-only until Stripe Connect and payout gates are complete.

Admin portal:

- Dashboard, jobs, couriers, verification, payments, payouts, refunds, disputes, and audit views should be read-only until action flows are hardened.
- Verification, suspension, refund, payout, and dispute actions require reason capture and audit logging.
- Admin tables/cards should never expose secrets or private document URLs.

## Testing Checklist

- Verify normal customer, courier, and admin roles separately; do not rely only on an admin account.
- Confirm REST permission callbacks deny cross-role and cross-owner access.
- Confirm frontend values are escaped and REST-rendered values are inserted as text.
- Confirm mobile portal navigation has no horizontal overflow.
- Confirm unsafe actions remain disabled/hidden until backend validation exists.
- Confirm Stripe test-mode payment intent creation uses server-side totals only.
- Confirm webhook failures, duplicate webhook events, and invalid signatures are handled safely.
