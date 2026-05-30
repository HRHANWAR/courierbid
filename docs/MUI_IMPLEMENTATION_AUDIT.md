# MUI Implementation Audit

## Real MUI Decision

Real MUI is not suitable for direct use in the current CourierBid WordPress theme.

Can use real MUI directly: no

Why:

- No root `package.json` exists for a React app.
- No `vite.config.*`, `tsconfig.json`, or `next.config.*` was found at the project root or inside the CourierBid theme.
- No React mount, `ReactDOM`, `createRoot`, `hydrateRoot`, `@mui/*`, or `@emotion/*` usage was found in CourierBid source files.
- The active frontend stack is WordPress PHP templates, shortcodes, vanilla JavaScript, `style.css`, and a theme-local Tailwind CSS CLI build.

Frontend stack found:

- WordPress theme PHP and block templates.
- Vanilla JavaScript in `assets/js/portal-live.js`.
- Tailwind CSS v4 CLI as an enhancement layer.
- `style.css` as the stable CourierBid design system.

React mount found: no

Build tool found:

- Tailwind CLI only, through `wp-content/themes/courierbid-theme/package.json`.

Packages installed: none

## Path Used

The safe path is a MUI-inspired CSS/Tailwind design layer, not real MUI React components.

This preserves the WordPress PHP/CSS/JS architecture and avoids adding an unused React runtime or splitting UI behavior across two rendering systems.

## Components And Styles Updated

MUI-inspired classes added or aliased:

- `.cb-button-contained`
- `.cb-button-outlined`
- `.cb-button-text`
- `.cb-button-danger`
- `.cb-button-success`
- `.cb-button-warning`
- `.cb-card-elevated`
- `.cb-paper`
- `.cb-alert`
- `.cb-alert-info`
- `.cb-alert-success`
- `.cb-alert-warning`
- `.cb-alert-error`
- `.cb-text-field`
- `.cb-tabs`
- `.cb-chip`
- `.cb-dialog-panel`

Existing CourierBid classes remain supported and were not removed:

- `.cb-button`
- `.cb-card`
- `.cb-dashboard-card`
- `.cb-status-pill`
- `.cb-badge`
- `.cb-admin-panel`
- Portal-specific `.cb-*` classes

## Files Changed

- `wp-content/themes/courierbid-theme/style.css`
- `wp-content/themes/courierbid-theme/assets/js/portal-live.js`
- `wp-content/themes/courierbid-theme/templates/front-page.html`
- `wp-content/themes/courierbid-theme/inc/internal-pages.php`
- `wp-content/themes/courierbid-theme/inc/customer-portal.php`
- `wp-content/themes/courierbid-theme/inc/courier-portal.php`
- `wp-content/themes/courierbid-theme/inc/admin-portal.php`

## Safety Rules Preserved

No backend marketplace logic was changed.

The pass did not change:

- REST permissions
- State transitions
- Stripe payment, refund, or test-mode logic
- Payout readiness gates
- Proof upload permissions
- Private file access
- Role permissions
- Audit logs
- Disabled dangerous action behavior

Disabled finance, payout, refund, proof, dispute, bid acceptance, and admin actions remain disabled or backend-driven.

## QA Notes

Required checks after this pass:

- Tailwind build and minified build.
- JavaScript syntax check for `portal-live.js`.
- WordPress runtime load check.
- REST health check.
- Browser checks for public, customer, courier, and admin routes.
- Mobile checks for overflow and touch target behavior.

## Future Migration Notes

If CourierBid later adds a real React/Vite/Next app:

1. Install MUI only inside that React app.
2. Keep PHP templates on the MUI-inspired CSS layer unless those screens are migrated.
3. Create a shared MUI theme that maps CourierBid colors, status tones, radius, and focus rings.
4. Do not use frontend component state to bypass server-side permissions or marketplace safety gates.
5. Keep Stripe, payout, refund, proof, dispute, bid acceptance, private files, roles, and audit behavior server-owned.
