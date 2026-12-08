---
name: bug-hunt-areas-features-modules
description: Hunt of Site Settings › Features, the Modules board (2026-12-08): the Tickets row said On while no ticket could be given; what read clean
module: features_modules
---

## What did the hunt read?
- `includes/fn/features_modules.php`, `includes/settings/features.php` (board and every folded card's marker), `features.save.php`, the board script in `backend.src.js` (line swap, count), the switch readers and savers of Courses, Tickets, Visitor notifications, Maps, Clicks and scrolling, Content approval; `tests/settings_features_modules_test.php`.
- On a sandbox at 1440 light and 390 dark: the Features pane with Tickets on and Commerce off, with no tickets key, and after a save that made the key; the switch turned off and on again.

## What did it fix?
- Tickets switched on while Commerce was off, or while the tickets key was missing or did not open with the site's encryption key, still said "A ticket with a QR code for each place a completed order reserves". No ticket is given then (`pg_event_tickets_on()` needs the key; a ticket comes only from a completed order). The row now says why in place of its on line, also after it is turned off and on in the dialog (`pg_features_tickets_blocked()`, the row's `blocked`).
- Test: `test_settings_features_modules_tickets_says_why_it_gives_none`.

## What read clean?
- Every switch keeps its old name and id; each folded card's marker (`page_clicks_card`, `place_map_card`, `site_push_card`, `content_approval_card`, `search_tuning_card`) is drawn under the same condition as its board row, so a save never reads an undrawn switch as off. The Workspace row and its save share one condition (the column).
- Speed, Badge, Sharing and Site search fields are drawn on every install, so the unconditional config UPDATE never blanks them.
- Content approval: drawn and saved for designers and administrators only. The save passes the form token check in `includes/settings/screen.php`. Every row's text goes through `lang()`; every tone class and icon exists.

## What was left, and why?
- Visitor notifications switched on without push keys (`pg_push_available()`) sends nothing while its row says on: its folded row's line is `features_fold.php`, outside this hunt; not changed.

Related: docs/memory/ui/settings-features.md, docs/memory/commerce/event-tickets-key.md
