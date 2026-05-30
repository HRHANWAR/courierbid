# AI Agent Instructions

This is the CourierBid Marketplace Platform, a local WordPress Studio project. It is a WordPress-based courier bidding SaaS marketplace.

For Studio-specific commands and constraints, read `STUDIO.md`. In this project, WP-CLI commands must be run as `studio wp ...`, not bare `wp ...`.

## How Agents Should Work
- Read relevant files before editing.
- Plan meaningful code changes before implementing them.
- Prefer small, safe, reviewable changes over broad rewrites.
- Keep implementation aligned with `CLAUDE.md`, project documents, and local code patterns.
- Explain what changed after every task, including files touched and how to test.
- Do not create commits unless the user explicitly asks.

## Repo Boundaries
- Do not edit WordPress core files in `wp-admin/` or `wp-includes/`.
- Do not modify bundled/default WordPress themes or third-party plugins unless explicitly asked.
- Do not remove or modify WordPress Studio SQLite files, `wp-content/db.php`, or Studio must-use SQLite integration files.
- Do not hardcode local ports, production URLs, API keys, Stripe secrets, webhook secrets, or storage credentials.

## Plugin-First Architecture
- Marketplace logic must live in `wp-content/plugins/courierbid-marketplace`.
- The plugin owns jobs, bids, courier verification, payments, payouts, disputes, messages, notifications, REST APIs, audit logs, and integrations.
- Use custom database tables for high-volume marketplace data.
- Use WordPress users, roles, and capabilities for accounts and permissions.
- Use admin pages for operations and settings.
- Use REST routes for customer/courier portal actions.

## Theme Responsibilities
- The custom theme will be `wp-content/themes/courierbid-theme`.
- The theme should handle presentation, templates, styles, design tokens, public pages, and portal UI.
- Do not put Stripe logic, payout rules, bid acceptance rules, dispute rules, verification rules, or database writes in the theme.
- Theme code should consume plugin data through REST endpoints, template tags, blocks, shortcodes, or view models exposed by the plugin.

## WordPress Coding Standards
- Use WordPress hooks, filters, activation/deactivation hooks, REST APIs, admin pages, shortcodes, and blocks appropriately.
- Add `ABSPATH` direct-access guards to PHP files.
- Use nonces for form actions and browser-submitted state changes.
- Use `current_user_can()` and explicit capability checks for sensitive actions.
- Every REST route must have a real `permission_callback`.
- Sanitize all input and validate important values server-side.
- Escape all output using the correct escaping function for context.
- Use `$wpdb->prepare()` for dynamic SQL.
- Use `dbDelta()` and versioned migrations for schema creation/updates.
- Add comments only when logic is complex, security-sensitive, or explains a business invariant.

## Security And Privacy
- Never trust frontend totals for money, fees, payouts, refunds, or commissions.
- Never expose private courier documents, proof files, internal notes, or Stripe identifiers through public endpoints.
- Protect contact details before bid acceptance and payment.
- Audit-log sensitive actions: payment, payout, refund, dispute, verification, suspension, role/capability, settings, and manual admin changes.
- Ask before destructive changes, data deletion, schema resets, or irreversible migrations.

## Stripe And Money Rules
- Do not create real production Stripe logic until explicitly requested.
- Use server-side Stripe calls only; frontend receives publishable-key-safe values or client secrets only when appropriate.
- Stripe webhooks must verify signatures and process events idempotently.
- Payouts must never release before proof of delivery, completion, and dispute checks.
- Store Stripe IDs and status snapshots, never Stripe secrets.

## Studio Workflow
- Use `studio site status` to inspect local site status.
- Use `studio site start --skip-browser` if the site must run.
- Use `studio wp plugin activate courierbid-marketplace` to activate the custom plugin.
- Use `studio wp eval` instead of `wp shell`.
- Remember Studio uses SQLite integration locally; avoid unsupported SQL features such as `FULLTEXT` indexes.

## Change Discipline
- Before editing a file, understand whether changes are related to the task.
- Preserve unrelated user changes.
- Do not refactor unrelated areas just because they are nearby.
- Keep marketplace logic inside the plugin and UI presentation inside the theme.
- After implementation, provide a concise summary and a test plan.
