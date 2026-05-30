# CourierBid MVP Launch Checklist

This checklist tracks QA, security, accessibility, mobile, Stripe webhook, and Cloudways readiness for the WordPress-based CourierBid Marketplace implementation.

## Local WordPress Studio
- Activate the plugin with `studio wp plugin activate courierbid-marketplace`.
- Confirm activation runs migrations `001_initial_schema.sql` and `002_mvp_alignment.sql`.
- Confirm `GET /wp-json/courierbid/v1/health` returns success.
- Confirm the CourierBid admin menu loads for an administrator.

## Role And Permission QA
- Create users for `cbm_customer`, `cbm_courier`, support, finance, verification, and SEO roles.
- Confirm customers can create and view only their own jobs.
- Confirm couriers cannot bid until their courier profile is approved.
- Confirm admins can access admin summary and verification endpoints.
- Confirm IDOR checks return 403/404 for another user's jobs, bids, disputes, proofs, and payments.

## Job And Bid Lifecycle QA
- Customer creates a draft job.
- Customer submits an open job.
- Approved courier views the job feed.
- Courier places one bid and cannot place a duplicate pending bid.
- Courier edits and withdraws only their own pending bid.
- Customer views bids on their own job.
- Customer accepts one bid; other bids become rejected.
- Fee snapshots are calculated server-side.

## Delivery And Dispute QA
- Accepted courier confirms pickup.
- Assigned courier uploads delivery proof reference.
- Job enters delivered state and opens dispute window.
- Customer files dispute inside the dispute window.
- Admin resolves dispute with notes.
- WP-Cron payout eligibility never completes a job with an active dispute.

## Stripe Test-Mode QA
- Configure only test-mode secrets in environment or private config.
- Confirm webhook endpoint rejects missing/invalid signatures.
- Confirm valid test webhook payloads are recorded idempotently in `cbm_webhook_events`.
- Do not enable live PaymentIntent, transfer, refund, or payout logic until test-mode lifecycle is verified.

## File Privacy QA
- Courier document references are never exposed publicly.
- Proof references are never exposed publicly.
- Future R2/S3 signed URL access must check ownership/capability before returning URLs.

## Accessibility And Mobile QA
- All forms have labels.
- Buttons and links are keyboard accessible.
- Customer/courier portal shortcodes remain usable at mobile widths.
- Error, empty, loading, success, and disabled states are represented before launch UI work is complete.

## Cloudways Launch Readiness
- HTTPS enabled.
- Backups configured and tested.
- Production secrets stored outside git.
- Stripe live webhook URL configured only after test-mode sign-off.
- Email provider configured with bounce/spam handling.
- Legal pages published: terms, privacy, cookie policy, courier agreement.
- Monitoring/logging enabled for PHP errors, REST failures, Stripe webhook failures, and payment state transitions.

