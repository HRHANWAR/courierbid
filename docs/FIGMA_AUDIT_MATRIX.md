# CourierBid Figma Audit Matrix

Figma source: `https://www.figma.com/design/qoIi9DphJ3InELNBaALsEC/CourierBid-Marketplace-%E2%80%94-UI-UX-Design?node-id=0-1&m=dev`

Audit date: 2026-05-30

## Executive Summary

The latest Figma file was re-read through the Figma MCP. The current file exposes one top-level page only:

- `0:1` - `01 Cover`

The only design frame found in that page is:

- `24:2` - `Cover`

No current Figma pages, frames, components, variants, public website screens, auth screens, customer portal screens, courier portal screens, admin portal screens, payment/refund/dispute states, proof/tracking states, payout states, mobile variants, loading states, empty states, error states, or disabled states were exposed by the latest file.

This means the current WordPress implementation is substantially broader than the latest Figma source. The previous multi-page Figma mapping in this document should no longer be treated as confirmed current Figma scope unless the missing pages are restored in Figma or a new file/node URL is supplied.

No backend marketplace logic was changed during this audit. No dangerous actions were enabled. No safe visual implementation was made because the latest Figma file does not contain runtime UI screens to implement.

## Latest Figma Inventory

| Figma page | Frame/screen/component | Role | Intended route/page | Desktop/tablet/mobile? | Current WordPress equivalent | Status | Notes |
|---|---|---|---|---|---|---|---|
| `01 Cover` (`0:1`) | `Cover` frame (`24:2`) | Developer handoff / cover | None | Desktop 1440 x 718 | Documentation/reference only | Matched as non-runtime asset | Cover uses navy background, Inter typography, title, subtitle, service taxonomy, tech stack pill, version line |
| `01 Cover` | `COURIERBID` label | Brand marker | None | Desktop | Brand tokens in `style.css` / homepage nav | Minor visual mismatch | Figma uses wide letter spacing and pale blue on navy; runtime brand is normal nav text |
| `01 Cover` | `CourierBid Marketplace` title | Handoff title | None | Desktop | No runtime equivalent required | Matched | Not a site screen |
| `01 Cover` | Tech stack pill | Handoff metadata | None | Desktop | Docs mention WordPress, Figma, Cursor, Stripe Connect, Cloudways | Matched | No runtime UI required |
| Missing from latest Figma | Public website screens | Public | `/`, public routes | None exposed | `front-page.html`, `internal-pages.php` | Missing screen in Figma | WordPress implementation exists, but latest Figma no longer confirms visual parity |
| Missing from latest Figma | Auth/register/login screens | Public/account | `/login/`, `/register/`, `/forgot-password/` | None exposed | `internal-pages.php` | Missing screen in Figma | WordPress implementation exists; no latest Figma variant available |
| Missing from latest Figma | Customer portal | Customer | Customer routes | None exposed | `customer-portal.php` | Missing screen in Figma | WordPress implementation exists; no current Figma comparison possible |
| Missing from latest Figma | Courier portal | Courier | Courier routes | None exposed | `courier-portal.php` | Missing screen in Figma | WordPress implementation exists; no current Figma comparison possible |
| Missing from latest Figma | Admin portal | Admin | Admin routes | None exposed | `admin-portal.php` | Missing screen in Figma | WordPress implementation exists; no current Figma comparison possible |
| Missing from latest Figma | Tracking/proof screens | Customer/courier/admin/public | Tracking/proof routes | None exposed | Theme portals + proof REST services | Missing screen in Figma | Backend-sensitive; keep permissions unchanged |
| Missing from latest Figma | Payment/refund/dispute states | Customer/admin | Checkout/refund/dispute routes | None exposed | Theme portals + plugin payment/refund/dispute services | Missing screen in Figma | Backend-sensitive; test-mode only |
| Missing from latest Figma | Payout states | Courier/admin | Payout routes | None exposed | `CBM_Payouts`, courier/admin UI shells | Missing screen in Figma | Unsafe to infer; payout release remains disabled |
| Missing from latest Figma | Design system/components | All | Shared classes | None exposed | `style.css`, `theme.json`, Tailwind input, `.cb-*` classes | Missing component library in Figma | Existing button/card/form/alert systems continue as site-owned implementation |
| Missing from latest Figma | Mobile/tablet variants | All | Responsive routes | None exposed | Responsive CSS/Tailwind utilities | Missing mobile variant | Continue mobile QA, but do not claim Figma parity |

## Current Figma Design Details Found

| Design attribute | Figma value | WordPress status | Notes |
|---|---|---|---|
| Primary cover background | `#1e3a5f` | Matched token | `--cb-navy` and `CourierBid Navy` use `#1e3a5f` |
| Brand/secondary blue | `#93c5fd` | Partial | Site has `--cb-blue-soft: #6699ff` and pale blue `#e1effe`; exact `#93c5fd` is not a runtime token |
| Cover title | Inter Bold, 88px, white | Not runtime | Site display type uses smaller responsive scales for public pages |
| Body/subtitle | Inter Regular, `#cbd5e1`, 22px | Partial | Theme includes Inter and `--cb-navy-text: #c7d6eb` |
| Radius | 12px tech-stack pill | Matched | `--cb-radius: 12px` exists |
| Cover spacing | 80px padding, 24px vertical stack | Partial | Theme spacing tokens include 24px and large section gutters |
| Tech stack terms | WordPress, Figma, Cursor, Stripe Connect, Cloudways | Matched in docs/product architecture | No runtime change needed |

## WordPress Surfaces Reviewed

Theme:

- `wp-content/themes/courierbid-theme/templates/front-page.html`
- `wp-content/themes/courierbid-theme/inc/internal-pages.php`
- `wp-content/themes/courierbid-theme/inc/customer-portal.php`
- `wp-content/themes/courierbid-theme/inc/courier-portal.php`
- `wp-content/themes/courierbid-theme/inc/admin-portal.php`
- `wp-content/themes/courierbid-theme/assets/js/portal-live.js`
- `wp-content/themes/courierbid-theme/style.css`
- `wp-content/themes/courierbid-theme/theme.json`
- `wp-content/themes/courierbid-theme/assets/css/tailwind-input.css`
- `wp-content/themes/courierbid-theme/assets/css/tailwind.css`
- `wp-content/themes/courierbid-theme/assets/css/tailwind.min.css`

Plugin:

- `wp-content/plugins/courierbid-marketplace/includes/class-cbm-rest-api.php`
- `wp-content/plugins/courierbid-marketplace/includes/class-cbm-permissions.php`
- `wp-content/plugins/courierbid-marketplace/includes/class-cbm-jobs.php`
- `wp-content/plugins/courierbid-marketplace/includes/class-cbm-bids.php`
- `wp-content/plugins/courierbid-marketplace/includes/class-cbm-couriers.php`
- `wp-content/plugins/courierbid-marketplace/includes/class-cbm-delivery.php`
- `wp-content/plugins/courierbid-marketplace/includes/class-cbm-payments.php`
- `wp-content/plugins/courierbid-marketplace/includes/class-cbm-payouts.php`
- `wp-content/plugins/courierbid-marketplace/includes/class-cbm-refunds.php`
- `wp-content/plugins/courierbid-marketplace/includes/class-cbm-disputes.php`
- `wp-content/plugins/courierbid-marketplace/includes/class-cbm-stripe.php`
- `wp-content/plugins/courierbid-marketplace/includes/class-cbm-audit-log.php`
- `wp-content/plugins/courierbid-marketplace/includes/class-cbm-database.php`

Docs:

- `docs/FIGMA_AUDIT_MATRIX.md`
- `docs/IMPLEMENTATION_CHANGELOG.md`
- `docs/MVP_LAUNCH_READINESS.md`
- `docs/TAILWIND_INTEGRATION.md`
- `docs/SHADCN_BUTTON_AUDIT.md`
- `docs/MUI_IMPLEMENTATION_AUDIT.md`
- `docs/FULL_TEST_AND_DATABASE_REPORT.md`

Note: the requested `class-cbm-audit.php` appears in this codebase as `class-cbm-audit-log.php`.

## Figma vs WordPress Audit Matrix

| Figma item | WordPress file/component | Match level | New Figma change | Site update needed | Backend dependency | Risk | Priority |
|---|---|---|---|---|---|---|---|
| Cover page only | Docs/reference | Matched | Latest Figma file contains cover/handoff page only | None | None | Low | P3 |
| Navy cover background | `style.css`, `theme.json` tokens | Matched | `#1e3a5f` confirmed | None | None | Low | P3 |
| Inter typography | `theme.json`, `style.css` | Matched | Inter confirmed in cover | None | None | Low | P3 |
| Pale blue cover label | `style.css` tokens | Minor visual mismatch | Figma uses `#93c5fd`; site has related but not exact token | Optional token alias only if future screens need it | None | Low | P3 |
| Public homepage | `front-page.html`, `style.css` | Missing screen | Not present in latest Figma | No safe Figma-driven update possible | None | Medium | P2 |
| Public internal pages | `internal-pages.php` | Missing screen | Not present in latest Figma | No safe Figma-driven update possible | None | Medium | P2 |
| Auth screens | `internal-pages.php` | Missing screen | Not present in latest Figma | No safe Figma-driven update possible | WordPress auth | Medium | P2 |
| Customer portal | `customer-portal.php`, `portal-live.js` | Missing screen | Not present in latest Figma | Continue site-owned QA only | REST/customer data | Medium | P2 |
| Courier portal | `courier-portal.php`, `portal-live.js` | Missing screen | Not present in latest Figma | Continue site-owned QA only | REST/courier data | Medium | P2 |
| Admin portal | `admin-portal.php`, plugin admin routes | Missing screen | Not present in latest Figma | Continue site-owned QA only | Admin capabilities | Medium | P2 |
| Buttons | `.cb-button`, shadcn/MUI-inspired classes | Missing component | No current component variants exposed | Keep current button system | None | Low | P3 |
| Cards/containers | `.cb-card`, `.cb-paper`, `.cb-card-elevated` | Missing component | No current card variants exposed | Keep current card system | None | Low | P3 |
| Forms | `.cb-form-*`, portal forms | Missing component | No form specs exposed | Keep current form system | Validation/security owned by plugin/theme | Medium | P3 |
| Tables | Portal/admin tables | Missing component | No table specs exposed | Keep current responsive/card fallback system | Data and permissions | Medium | P3 |
| Alerts/badges/status pills | `.cb-alert`, `.cb-badge`, `.cb-status-pill` | Missing component | No state variants exposed | Keep current state system | State machine | Medium | P3 |
| Empty/loading/error/disabled states | Theme/JS state renderers | Missing component | No current states exposed | Keep current safe states | REST/backend status | Medium | P3 |
| Payment/refund UI | Customer/admin portal + plugin services | Backend-dependent | Not present in latest Figma | Do not infer UI changes | Stripe test-mode/payment/refund services | High | P1 |
| Proof/private files | Customer/courier/admin proof UI + delivery service | Backend-dependent | Not present in latest Figma | Do not infer UI changes | Proof permissions/private files | High | P1 |
| Payout UI | Courier/admin payout panels + `CBM_Payouts` | Unsafe to implement now | Not present in latest Figma | Keep release disabled | Stripe Connect transfers | Critical | P1 |
| Bid acceptance UI | Customer portal + jobs/bids services | Backend-dependent | Not present in latest Figma | Do not infer state changes | Bid state machine | High | P1 |
| Mobile variants | Responsive CSS/Tailwind utilities | Missing mobile variant | No mobile frames exposed | Continue browser QA without claiming Figma parity | None | Medium | P2 |

## Implementation Queue

| Priority | Figma update | Site area | Files to change | Safe to implement now? | Backend dependency | Notes |
|---|---|---|---|---|---|---|
| 1 | None: current Figma has no runtime UI update | Runtime site | None | No | N/A | Avoid inventing changes from missing screens |
| 2 | Restore/export Figma public website screens | Public pages | `front-page.html`, `internal-pages.php`, `style.css` after new Figma evidence | Later | None | Needs Figma pages/frames |
| 3 | Restore/export component library | Buttons/cards/forms/states | `style.css`, `theme.json`, Tailwind input after new Figma evidence | Later | None | Current `.cb-*` system remains stable |
| 4 | Restore/export portal screens | Customer/courier/admin portals | Portal PHP/JS/CSS after new Figma evidence | Later | REST data/permissions | Keep actions backend-driven |
| 5 | Restore/export mobile variants | Responsive UI | CSS/Tailwind after new Figma evidence | Later | None | Continue mobile QA separately |
| 6 | Payment/refund/proof/dispute/payout designs | Finance/proof/risk flows | Theme only after backend-safe review | Partial later | Backend safety gates | Do not change logic from Figma alone |
| 7 | Payout release or destructive action designs | Admin finance/destructive actions | None now | No | Stripe Connect, audit, capabilities | Unsafe; remains blocked |

## New Figma Updates Found

- The current file exposes only `01 Cover`.
- The cover confirms the handoff positioning: "UI/UX Design System · Component Library · Screen Mockups · Developer Handoff".
- The cover confirms the platform taxonomy: "Courier · Parcel · Freight · Pallet · Same-day · Next-day · Multi-drop".
- The cover confirms the tech stack labels: WordPress, Figma, Cursor, Stripe Connect, Cloudways.
- No current runtime screen updates were found.

## Updates Already Implemented In WordPress

The WordPress site already contains broad implementation coverage from previous passes:

- Public homepage and internal public routes.
- Auth/register/login views.
- Customer portal views for dashboard, jobs, bids, post-job, payment, tracking, proof, disputes, support, reviews, profile/settings/payment methods.
- Courier portal views for dashboard, jobs, bids, deliveries, documents, earnings, payout readiness, profile/settings.
- Admin portal views for dashboard, jobs, couriers, customers, bids, payments, payouts, refunds, disputes, settings, and locked/read-only operational panels.
- Shared `.cb-*` button, card, form, alert, badge, tabs, and responsive utility systems.
- Tailwind CSS v4 enhancement layer with Preflight disabled.
- Stripe test-mode payment/refund services and payout readiness with release disabled.

These implementations cannot be newly confirmed against the latest Figma file because their matching Figma frames are not present in the current MCP metadata.

## Unsafe Or Backend-Dependent Changes

Do not implement from this Figma audit:

- Live payout release.
- Stripe Connect transfers.
- Live Stripe mode.
- Destructive admin actions.
- Private contact reveal.
- Payment/refund amount changes.
- Bid acceptance logic changes.
- Proof upload permission changes.
- Dispute/refund state machine changes.
- Database schema changes.
- REST route behavior changes.

## Final Recommendation

Treat the latest Figma file as an incomplete design source for runtime implementation. The current WordPress site should not receive Figma-driven runtime updates until the missing Figma pages, screen frames, component library, variants, and mobile states are restored or a new Figma URL is provided.

Recommended next design action: ask the designer to restore/publish the full design pages or provide node-specific URLs for public, customer, courier, admin, payment/refund/proof/payout, component-library, and mobile frames. After that, rerun this audit and apply only safe visual/content changes first.
