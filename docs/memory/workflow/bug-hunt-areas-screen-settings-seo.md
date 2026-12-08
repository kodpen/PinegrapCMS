---
name: bug-hunt-areas-screen-settings-seo
description: Screen hunt of Site Settings › SEO (2026-12-08): the five rows closed and open, held against boards A and C; what was fixed and what read clean
---

## Which area was it?
- `screen-settings-seo` of `bug-hunt-areas-11.md`: `includes/settings/seo.php`, `seo.save.php`, held against `ui/settings-last-panes-drawing.md` boards A and C, `ui/settings-seo.md` and `ui/settings-seo-open-rows.md`. The Site icon rows were hunted before (#14293).
- Opened on the sandbox (welcome.php, admin, the settings dialog's SEO pane) at 1440 and 390 px, light and dark: the pane as it arrives, each row opened, no title and no description, a 138-character title, a closed site, a refused save (invalid JSON-LD with its row closed, transit max under min), Update Bot IP Lists, the share card on where the server cannot draw, the settings search to a field in a closed row.

## What was fixed? (PR #14334)
- Structured data's line said "On · shipping and returns told to Google Merchant" with the Merchant Country blank, while the site prints no shipping or return block without a country. `pg_seo_fold_merchant_filled()` now takes the country too. Test `test_settings_seo_fold_structured`.

## What was read clean?
- No PHP notice in the pane, no console error in any state; nothing overflows at 390 px. Every row's line follows the save (closed site with its pill, title missing with its pill, share card not drawn with its pill).
- Block All Search Engines writes the rule, sets the fold's line count, says "already added" a second time. A refused field in a closed row opens the row and is marked. Return in a field saves without fetching the bot lists; the button fetches them.
- Left as built: the row line cut with an ellipsis on a phone beside a pill (the fold row's shared rule), and the code folds' line counts not following typing (they are read again on save).

Related: docs/memory/workflow/bug-hunt-areas-11.md, docs/memory/ui/settings-seo.md
