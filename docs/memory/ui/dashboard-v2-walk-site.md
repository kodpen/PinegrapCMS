---
name: dashboard-v2-walk-site
description: Logic walk of the new dashboard's site cards and edit mode (#12538): what was walked, the four faults fixed, the four questions asked
---

## What was walked?
- On a sandbox with seeded rows (4 waiting comments, live and earlier visits, firewall rows and failed sign-ins, performance rows, a faked Search Console and Analytics link): each card's figures against the list its links open, Approve to the end, the Activity chips, the firewall's period pill, and edit mode's add, remove, move, settings, Save, Cancel and re-adding a card removed in an earlier session (`workflow/logic-walk.md`).
- States: data, nothing (every row out of its window), a Manager, a contributor with no grant (shut out of the panel), 1,440, 1,024 and 390 px.

## What held?
- Every count opened as many rows: comments 4 = 3 bubbles + "1 more waiting", and Next up said 4; after Approve both said 3. Firewall's Blocked = the sum of Most blocked. Online Engagement's count = its landing pages.
- Edit mode: add, remove, move, Save survived a reload; Cancel put back order, widths and removed cards and left no grip or inert body. All 20 links on the cards answered without a warning.

## What did #12538 fix?
- The Compare row of a card's settings showed on Firewall, Google Search and Visitor map, which never read it. A card now carries `compare` in `pg_dashboard_v2_cards()` (true for pipeline, visitors, shop, recovery), sent in `config.cards`; `openSettings()` draws the row only for those. `tests/dashboard_v2_cards_test.php` ties the flag to the card file reading `$compare`. Google Search always sets its figures against the period before.
- Google Search's "Google Search Console" link opened the screen's default 28 days while the card showed 7 (203 clicks became 812). It now opens `search_console.php?days=7|28` (`pg_dashboard_v2_gsearch_url()`); the card's latest day opens 7.
- Google Analytics showed "up 3.0 points" in English on a Turkish panel: the key was chosen by a ternary inside `lang(array('string' => …))`, which the translation check cannot see. `pg_dashboard_v2_ga_rate_note()` writes each key literally; a test refuses a ternary-chosen string in `ga.php`.
- Performance's empty line said "the selected period" on a card without one; it now says "No requests were recorded in the last 24 hours."

## What was asked of the architect?
- In the PR body under "Decision question": no list shows exactly the waiting comments; File Management's "% full" counts the whole disk's free space; "Today" means the last 24 hours on Firewall and Google's latest day on Google Search; Firewall's Bots tile counts bot requests that were allowed.

Related: docs/memory/workflow/logic-walk.md, docs/memory/ui/dashboard-v2-content-cards.md, docs/memory/ui/dashboard-v2-edit-mode.md
