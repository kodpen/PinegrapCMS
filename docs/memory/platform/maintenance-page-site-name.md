---
name: maintenance-page-site-name
description: The page a visitor meets while maintenance mode holds: a card with the site's name and the message, no page of the site
module: forms
---

## What does a visitor see while maintenance mode holds?
- A card in the panel's frame (`pg_secure_card()`): the site's name as the heading, the message under it, with the end time when one is set. `output_error()` hands `get_error_screen()` the card (`pg_maintenance_card()`) for a 503 while the visitor is kept to the panel.
- The name is `ORGANIZATION_NAME`, the same as `^^__site_name^^`: `init.php` read it with the settings, so the page asks the database nothing more. Without a name the heading is "Down for Maintenance".
- Nothing else of the site is shown: no logo, menu, address or page. The site's own error page, designed or legacy, is never drawn while the mode holds (`maintenance-mode-sign-in.md`).
- A new site waiting for its first design (`install-design-later.md`) gets the same card with its own sentence.

## What was the symptom?
- The page was one bare line of text at the top left corner of a white page and did not say whose site it was.

Test: `tests/maintenance_page_name_test.php`.

Related: docs/memory/platform/maintenance-mode-health.md
