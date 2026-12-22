---
name: visitor-screen-title
description: Tab title and application name of the visitor-facing secure screens (sign-in, password, MFA, OAuth consent, kiosk): the site's name, never "Pinegrap <version>"
module: panel_favicon
---

## What does a visitor screen's tab title read?
- `<screen> - <site name>`: Site Settings' organization name (`ORGANIZATION_NAME`), trimmed, else the host. No "Pinegrap", no version, private label or not. `pg_panel_secure_title()`, escaped as `pg_output_page_title()`.
- Same screens as the site icon: `pg_panel_secure_visitor()` (the rule of `panel-favicon.md`, "Which screens wear the site's icon?"; never while installing). Staff screens of that frame keep `<screen> - Pinegrap <version> | <host>`, as `output_header()` does; under a private label both read `<screen> - <host>` (`private-label-panel-head.md`).
- `<meta name="application-name">` carries the same site name there; staff screens keep "Pinegrap CMS", or the site name under a private label.
- No visitor screen prints a `<title>` of its own.
- Owner (2026-12-19): visitor screens show the site's name in the tab title, because the title named the software and its exact version to anyone.

## How is it tested?
- `tests/panel_favicon_test.php`: `pg_panel_secure_title()` for visitor (name, trimmed, host fallback, escaping) and staff (with and without private label), `pg_panel_secure_visitor()` (install, Windows path), and that `output_header_secure()` uses it with no fixed "Pinegrap CMS" application name.
