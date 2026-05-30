# Phase 1-2 Checkpoint: Safety And Frontend Architecture

Date: 2026-05-29

## Checkpoint Status

- No git repository is available in this WordPress Studio project directory, so no implementation branch could be created.
- This checkpoint records the current audit baseline before Phase 1 safety hardening.
- Existing working plugin/theme code must be preserved. Backend marketplace logic should only be changed in small, reviewed patches.
- The structured audit artifact is saved at:
  `C:\Users\hrhan\.cursor\projects\c-Users-hrhan-Studio-courierbid-marketplace-platform\canvases\courierbid-project-audit.canvas.tsx`

## Current Frontend Stack

- WordPress PHP theme: `wp-content/themes/courierbid-theme`
- WordPress PHP plugin: `wp-content/plugins/courierbid-marketplace`
- Public pages and auth screens are PHP/block-template/shortcode driven.
- Customer, courier, and admin dashboards are PHP virtual routes and shortcodes.
- Frontend JavaScript is plain browser JavaScript in `assets/js/portal-live.js`.
- CSS is plain theme CSS in `style.css`.

## React / Tailwind / shadcn Decision

- React/Vite/Next build: not found.
- Mounted React app in plugin/theme: not found.
- Tailwind config: not found.
- shadcn/ui can be used directly: no, not without deliberately adding a React build/mount point first.
- Material Tailwind can be used directly: no, not without adding a Tailwind/React workflow first.

## Recommended UI Implementation Path

For the current project state, continue implementing Figma UI in:

- PHP theme templates and shortcodes.
- Existing `courierbid-theme` CSS design tokens.
- Plain JS for progressive REST hydration.

Only introduce React/shadcn after a separate, explicit architecture task creates a React mount/build pipeline for dashboard app areas.

## Phase 1 Safety Scope

Initial safety hardening should focus on:

- Server-side payment gate before courier pickup.
- Bid visibility/privacy after bid acceptance.
- Role/capability checks already present in REST and portal routing.
- Preserving Stripe/payment UI as disabled or test-mode only until payment lifecycle is complete.

