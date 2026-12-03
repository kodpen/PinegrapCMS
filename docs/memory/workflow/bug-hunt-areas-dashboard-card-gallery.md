---
name: bug-hunt-areas-dashboard-card-gallery
description: Screen hunt of the dashboard card gallery (2026-12-03, #13107, DG1-DG9) at 1440 and 390 px, light and dark: no fault found; what was opened and read clean
---

## Which area was it?
- The DG1-DG9 PRs (#12830, #12892, #12929, #12962, #12999, #13008, #13014, #13024, #13033): the eight new cards (Site search, Not found (404), SEO health, Form submissions, Customers, Marketplaces, Bookings, Site chat), the three-dot menu, Card settings on a card, the edit bar, the card styles.
- The 30 cards of `bug-hunt-areas-dashboard-cards.md` were not read again.

## What was opened on the sandbox?
- `welcome.php` at 1440 and 390 px, light and dark, the eight cards placed with `pgDash.place()`, as admin (role 0) and as `ayse.yilmaz` (role 3 with the forms, visitors and commerce rights and a booking staff row).
- Data added for the walk: site chat on with three open chats (waiting, just now, answered), two booking services and six bookings today (two over), three marketplace accounts (working, paused, in error with a long name), 404 log rows (long path, crawler hits, one a page answers), `site_search_daily` terms (long term, HTML-like term, found nothing), orders moved into the last year and the customer value job run.
- Each card empty and filled; Today and Last 30 Days through the period; every card link fetched (200, no "Access denied", the `#site_search` anchor there); the commerce, forms and calendars modules switched off; a locked role-3 default.

## What read clean?
- Gates: role 3 is offered Site search, Form submissions, Customers, Bookings and Site chat with the matching rights, never Not found (404), SEO health or Marketplaces; module off takes Form submissions, Customers, Marketplaces and Bookings away; Marketplaces is not offered without an account.
- Figures agree with their screens: SEO rows with the Pages filters (64, 8), Form submissions rows and "not answered in the last 24 hours" with Submitted Forms (13, 28), Site search tiles with the Visitors section (97, 36), Customers tiles with the Customers Report.
- Bookings: a staff member sees their own rows and requested count; times in the site's zone; over rows muted. Site chat: waiting first, warn tone from two minutes, "Answered" for a staff line. Marketplaces: error row first with "worked 3 hours ago".
- Menu: Card settings, Edit dashboard, Remove; the popover stays inside the window on the right column, the phone sheet; Escape returns focus to the three dots; a width change and Remove are saved, Undo puts the card back. Locked: no three dots on the eight cards.
- Edit band on a phone: "Unsaved changes" after a change; Card style faces and Paper, Outline, Tinted, Sunset in light and dark (Tinted takes each category's colour); no console error or horizontal scroll in any state.

## What was left?
- Nothing went to an issue. Seen and left as built: a locked dashboard still draws the period pill (a click changes the period for the visit, unsaved: `pgDash.periodChanged` skips the save while locked); the Site chat card is offered to a person whose chat list is empty, as `ui/dashboard-v2-chats-card.md` says.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-dashboard-cards.md
