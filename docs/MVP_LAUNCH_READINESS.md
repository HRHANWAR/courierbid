# CourierBid MVP Launch Readiness

## Verdict

Current verdict: **staging QA ready after blocker triage; not public MVP launch ready**.

## Safe To Demo

- Public website and portal UI.
- Customer job creation and dashboard flows.
- Customer bid comparison and safe bid acceptance flow.
- Stripe test-mode PaymentIntent flow.
- Courier proof upload after payment confirmation.
- Completion confirmation and admin completion approval.
- Dispute opening/resolution.
- Refund preparation and Stripe test-mode refund processing.
- Payout readiness with release disabled.

## Must Remain Disabled

- Live Stripe mode.
- Stripe Connect transfers.
- Courier payout release.
- Manual payment/refund amount overrides.
- Destructive admin actions.
- Evidence upload.
- Public/private contact reveal before safe backend state.
- Public tracking lookup until privacy-safe rules are implemented.

## Critical Blockers

| Blocker | Severity | Area | Required fix |
|---|---|---|---|
| Open courier job feed can expose full pickup/delivery addresses | Critical | Privacy/API | Role-specific safe job response shaping |
| Stripe operational refund IDs can flow outside admin scope | Critical | Stripe/API | Mask or admin-scope operational IDs |
| Private storage is under `wp-content` | Critical | Files | Move outside web root or use private object storage |
| Legacy/client-supplied private file references remain accepted | Critical | Files | Require server-managed upload records |
| Demo/example UI remains visible in some screens | High | UI | Hide in production or label clearly |
| Webhook replay/failure and duplicate race checks need hardening | High | Backend | Add QA and transactional/DB guards |
| Latest Figma file no longer exposes runtime screens/components | Medium | Design handoff | Restore full Figma pages/frames or provide node-specific URLs before claiming Figma parity |

## Figma And UI Readiness

The 2026-05-30 fresh Figma audit found only the `01 Cover` page and `Cover` frame in the latest Figma file. Current WordPress public, auth, customer, courier, admin, payment/refund/proof/payout, component-library, and mobile screens remain implemented from earlier work, but they cannot be revalidated against the latest Figma source until the missing design pages or node-specific URLs are available.

Launch impact:

- Not a direct functional blocker for internal staging QA.
- A launch-readiness blocker for claiming design parity or final design sign-off.
- Runtime marketplace safety rules are unchanged; no payment, payout, proof, dispute, bid, private-file, role, audit, REST, or schema behavior was changed by the Figma audit.

## Launch Options

### Internal Demo

Ready with caveats. Use seeded/test data and clearly state Stripe and refunds are test-mode only.

### Staging QA

Recommended next step. Run role-matrix, IDOR, webhook, proof access, refund, payout block, and mobile tests.

### MVP With Manual Payouts

Not ready yet. This is the recommended MVP money model after blockers are fixed.

### MVP With Stripe Connect Payouts

Not ready. Requires Connect onboarding, transfers, reconciliation, audit reasons, idempotency, webhooks, and finance admin controls.

## Recommended Next Order

1. Privacy-safe job response shaping.
2. Admin-only Stripe operational identifiers.
3. Production private file storage hardening.
4. Disable/remove production-visible demo data.
5. Webhook replay/failure hardening.
6. Duplicate bid/proof race protection.
7. Staging QA scripts.
8. Manual payout operations playbook.
