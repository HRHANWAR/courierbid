# shadcn/ui Button Audit

## Direct shadcn/ui Decision

Direct shadcn/ui usage is not recommended for the current CourierBid WordPress site.

Reason:

- The project does not have a root React, Vite, or Next application.
- The active frontend is WordPress PHP templates, shortcodes, vanilla JavaScript, theme CSS, and a theme-local Tailwind CSS CLI build.
- The theme package only installs `tailwindcss` and `@tailwindcss/cli`.
- No mounted React app or component pipeline was found for safely rendering shadcn/ui React components.

Recommended path:

- Do not install React or shadcn/ui into the WordPress theme only for buttons.
- Recreate the shadcn/ui Button design language with WordPress-safe CSS classes and existing `.cb-*` markup.
- Keep Tailwind as an enhancement layer and keep `style.css` as the stable CourierBid design system.

Risks avoided:

- Adding an unused React runtime to a PHP-rendered WordPress theme.
- Splitting button behavior across React and PHP templates.
- Accidentally bypassing backend-controlled disabled states for payments, bids, proof, disputes, payouts, refunds, private files, or admin actions.

## Implementation Approach

The button system now uses shadcn-inspired variant principles while preserving existing CourierBid classes.

Base:

- `.cb-button`
- Legacy-compatible aliases: `.cb-portal-button`, `.cb-link-button`, `.wp-element-button`, `.cb-card-link`

Variants:

- `.cb-button-primary`
- `.cb-button-secondary`
- `.cb-button-outline`
- `.cb-button-ghost`
- `.cb-button-link`
- `.cb-button-destructive`
- `.cb-button-danger` as a backwards-compatible destructive alias
- `.cb-button-success`
- `.cb-button-warning`
- `.cb-button-muted`

Sizes:

- `.cb-button-sm`
- `.cb-button-md`
- `.cb-button-lg`
- `.cb-button-icon`
- `.cb-button-full`

States:

- `.is-disabled`
- `.is-loading`
- `.is-locked`
- `.is-readonly`

Layouts:

- `.cb-button-row`
- `.cb-button-group`
- `.cb-card-actions`
- `.cb-form-actions`
- `.cb-action-bar`
- Existing portal row aliases remain supported.

## Usage Rules

- Use primary buttons for one main action per screen or card.
- Use secondary or outline buttons for navigation and supporting actions.
- Use ghost/link buttons for low-emphasis navigation such as login, learn-more, and footer actions.
- Use destructive styling only for destructive actions, and keep those actions disabled unless backend safety exists.
- Use warning or muted styling for locked, setup, verification, payment, payout, refund, proof, and read-only states.
- Real actions should use `<button>`.
- Navigation should use `<a>`.
- Disabled buttons should include `disabled` and `aria-disabled="true"` when appropriate.
- Links that must appear disabled should include `aria-disabled="true"` and must not bypass backend checks.

## Files Changed

- `wp-content/themes/courierbid-theme/style.css`
- `wp-content/themes/courierbid-theme/assets/js/portal-live.js`
- `wp-content/themes/courierbid-theme/templates/front-page.html`
- `wp-content/themes/courierbid-theme/inc/internal-pages.php`
- `wp-content/themes/courierbid-theme/inc/customer-portal.php`
- `wp-content/themes/courierbid-theme/inc/courier-portal.php`
- `wp-content/themes/courierbid-theme/inc/admin-portal.php`

## QA Notes

- Tailwind remains loaded before `style.css`.
- Tailwind Preflight remains disabled.
- The `.cb-*` class system remains the stable base.
- Dynamic buttons created in `portal-live.js` now include `.cb-button`, `.cb-portal-button`, a size class, and the appropriate variant class.
- Destructive buttons use `.cb-button-destructive` while retaining `.cb-button-danger` for compatibility.
- Locked finance, payout, refund, proof, dispute, bid acceptance, private contact, and admin actions remain disabled or backend-gated.

## Future Migration Path

If CourierBid later adds a real React/Vite/Next app:

1. Add shadcn/ui only inside that React app.
2. Keep WordPress PHP templates on the CSS button system unless those screens are migrated to React.
3. Map React Button variants to the same CourierBid visual meanings.
4. Keep backend-driven permissions and disabled states as the source of truth.
5. Do not use frontend component state to enable finance, payout, refund, proof, dispute, bid acceptance, private file, role, or audit-sensitive actions.
