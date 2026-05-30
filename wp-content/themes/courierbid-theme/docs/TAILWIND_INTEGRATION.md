# Tailwind CSS Integration

CourierBid uses Tailwind CSS as an optional utility layer inside the custom WordPress theme. The existing `style.css` and `.cb-*` design system remain the stable source of truth for current UI.

## Version And Packages

- Tailwind CSS: `tailwindcss` `^4.3.0`
- CLI package: `@tailwindcss/cli` `^4.3.0`
- Install location: `wp-content/themes/courierbid-theme`
- Install command used: `npm install -D tailwindcss @tailwindcss/cli`

## Build Commands

Run commands from `wp-content/themes/courierbid-theme`.

```bash
npm run tw:build
npm run tw:build:min
npm run tw:watch
```

## CSS Paths

- Input: `wp-content/themes/courierbid-theme/assets/css/tailwind-input.css`
- Development output: `wp-content/themes/courierbid-theme/assets/css/tailwind.css`
- Minified output: `wp-content/themes/courierbid-theme/assets/css/tailwind.min.css`

Do not compile Tailwind into `style.css`.

## WordPress Enqueue

Tailwind is enqueued in `wp-content/themes/courierbid-theme/functions.php` with handle `courierbid-tailwind`.

Order:

1. `courierbid-tailwind`
2. `courierbid-theme` (`style.css`)

This keeps legacy CourierBid styling dominant while allowing Tailwind utility classes to be used gradually.

## Preflight

Tailwind Preflight is disabled for the first integration pass.

The input imports only:

- `tailwindcss/theme.css`
- `tailwindcss/utilities.css`

Preflight should not be enabled until typography, forms, lists, buttons, block styles, portal screens, and WordPress output have been tested across public, customer, courier, and admin portal pages.

## Content Scanning

The Tailwind input uses v4 `@source` directives for:

- Theme root PHP files
- `templates/**/*.html`
- `inc/**/*.php`
- `assets/js/**/*.js`
- Plugin PHP under `wp-content/plugins/courierbid-marketplace`

Do not scan `node_modules`, WordPress core, vendor folders, docs, backups, or cache folders.

## Safe Usage Rules

- Keep `.cb-*` classes in place when updating existing components.
- Do not remove `.cb-*` base classes during Tailwind migration. Tailwind utilities are enhancements, not replacements.
- Add Tailwind utilities gradually for layout, spacing, and small one-off refinements.
- Do not replace entire templates with utilities in one pass.
- Do not use Tailwind utilities to bypass backend permission, payment, payout, refund, dispute, proof, bid acceptance, private file, role, or audit gates.
- Keep destructive, finance, payout, refund, dispute, and admin controls disabled unless backend safety already allows them.
- Prefer theme tokens already bridged in `tailwind-input.css`, such as `text-cb-ink`, `bg-cb-soft`, `text-cb-blue`, and `shadow-cb-card`.
- If a Tailwind utility conflicts with a `.cb-*` class, keep the `.cb-*` behavior unless a focused UI migration explicitly changes it.

## First Migrated Areas

The first controlled migration pass added utilities only to low-risk layout surfaces:

- Public homepage containers, card grids, button rows, CTA groups, and preview panels.
- Internal public navigation, footer grid spacing, and shared card-grid helper output.
- Customer portal shell, dashboard grids, job cards, button rows, post-job form rows, and empty/loading/error state grids.
- Courier portal dashboard cards, available job filters, bid panels, bid cards, delivery cards, and locked action button rows.
- Admin portal dashboard cards, KPI grids, filter bars, read-only panels, courier management cards, dispute summaries, and locked action groups.

Typical pattern:

```html
<article class="cb-portal-card min-w-0 overflow-hidden">
```

The `.cb-portal-card` class remains the stable base; Tailwind utilities improve wrapping, overflow, spacing, and responsive layout.

## Migration QA Notes

After adding or changing utility classes:

1. Run `npm run tw:build` and `npm run tw:build:min` from `wp-content/themes/courierbid-theme`.
2. Confirm `assets/css/tailwind.css` and `assets/css/tailwind.min.css` are regenerated.
3. Check homepage, public internal pages, customer portal, courier portal, and admin portal at desktop and mobile widths.
4. Confirm no horizontal overflow.
5. Confirm disabled/locked finance, payout, refund, dispute, proof, bid, contact, and admin actions remain disabled.
6. Confirm `.cb-*` visual styling still controls the main design.

## Final UI Consistency QA

The final UI consistency QA pass covered:

- Typography, buttons, cards, containers, panels, forms, tables, badges, state panels, locked states, and responsive layouts.
- Homepage, internal public pages, customer portal access/post-job routes, courier portal access/jobs/deliveries routes, and admin access/jobs/couriers/payments/disputes routes.
- Mobile widths around 390px plus compiled Tailwind utility presence and stylesheet load order.

Findings:

- Tailwind remains an enhancement layer loaded before `style.css`.
- Preflight remains disabled.
- `.cb-*` classes remain on key components and continue to control the core visual system.
- No horizontal overflow was found in checked mobile routes.
- Visible rough labels were cleaned up where found: payment preview, route map preview, courier earnings preview, and admin access copy.
- Remaining matches for terms such as `REST` or `mock` are developer comments, helper names, or internal code references rather than polished UI labels.

## Future Migration Guidance

Start with low-risk surfaces:

- Utility wrappers for spacing and responsive layout
- Button/card spacing experiments while preserving `.cb-button` and `.cb-card`
- Non-critical public page sections before portals

Avoid first:

- Forms with validation states
- Checkout/payment flows
- Proof upload controls
- Dispute/refund/payout/admin action controls
- WordPress admin or plugin admin screens
