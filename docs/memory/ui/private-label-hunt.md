---
name: private-label-hunt
description: Bug hunt of Private label branding (2026-12-22): where Pinegrap's own mark or name still showed, what read clean, what is left as an issue
module: panel_favicon
---

## What was fixed?
- The panel's fallback favicon and its `apple-touch-icon` were `icon-192.png`, Pinegrap's own mark, under a private label too. `pg_panel_favicon_app_links()` (`includes/fn/panel_favicon.php`) now links the brand's logo (`LOGO_URL`) for both, without `type` and `sizes`, which are not known. The row's tile stays the first icon. Test: `tests/panel_favicon_test.php`.

## What was left?
- Issue #17731, in `includes/fn/output.php`: the header draws the logo mirrored and about 12 px high when it is wide, the tab title keeps a stray " | ", `application-name` says "Pinegrap CMS" on staff screens.
- `router.php`'s "Software Configuration Error" page prints the product's name: the switch is a `config` column, and that page is drawn when the database cannot be read.
- A sender name falls back to "Pinegrap" only when both the organization name and the host are missing (returns, referral, order and store credit e-mails).

## What read clean?
- 106 panel screens read by an administrator under a private label: no link to pinegrap.com or kodpen.com; the word is left only in feature names (Pinegrap AI, the licence row of Connections), file paths and API names, the changelog, and the sample design's name.
- The footer prints no product lines, the account menu shows the footer links instead of Help and support, no manifest is linked, the sign-in, set-password and offline pages do not name the product.

Related: docs/memory/ui/brand-logo.md, docs/memory/ui/panel-favicon.md, docs/memory/ui/settings-appearance-footer-links.md
