---
name: panel-drawer-store-drawers
description: Store and operations drawers (sale, pack, pick waves, queues, volunteers, delivery problems, markets, marketplaces, feeds, programmes) on the floating default: faults fixed, what stays
---

## Which drawers are these?
- Recent local sales (`add_order.php`), Short pick (`pack.php`), Make a wave (`view_pick_waves.php`), the queue's Add place, Add desk, Add number and Transfer (`view_queue_places.php`, `edit_queue_place.php`, `queue_desk.php`).
- Volunteers: Add programme, Profile, Add shift, the shift (`view_volunteer_programmes.php`, `edit_volunteer_programme.php`, `includes/fn/volunteer_board_view.php`).
- Delivery problems (`includes/fn/delivery_problems.php`), Print a label (`includes/fn/shipment_label_chooser.php`), a market (`includes/fn/markets.php`), a marketplace (`marketplace_settings.php`), the supplier feed's three (`includes/fn/supplier_feed_screen.php`), the application programme's four (`view_application_programs.php`, `edit_application_program.php`).

## What was wrong on the floating default?
- Their head, body and foot sit in a `<form>` or flex `<div>`, so the default's child selector missed them: all three kept Bootstrap's 16 px. Fixed in the default (`panel-drawer-default.md`), for every drawer of the panel.
- The title, an `h5`, was 20/500; now 17/650 from the same default.
- Every foot carried `border-top p-5`: 16 px all round, its buttons 4 px off the body's 20 px line. The classes are gone; the default draws the line and 14 20.
- The marketplace drawer drew a line under its head (no tabs there; its Account/Pricing switch is in the body) and split its foot into two half-width buttons. Now no line, and Cancel (ghost) before Save at the right.
- Recent local sales' "All orders" stood in a bare `div` with 16 px sides; it is the drawer's foot now, the link at the left. Its head keeps the line: its rows run from line to line under it (board D, line 1).
- A short delivery problem drawer (`fit`) carried an inline `max-height: 88vh` meant for its phone sheet; from the side it stopped 96 px above the bottom gap. `.pg-dp-fit.drawer-bottom` keeps the cap on the sheet only.

## What was checked and stays?
- Board D: no fill in a head or foot, no fixed save bar, nothing sized `100vh`; the marketplace drawer's cards keep 14 px at 20 px from the line.
- On a phone most open as a sheet from the bottom (their scripts set `drawer-bottom`); the queue desk's Transfer, the marketplace, the supplier feed and Recent local sales stay side drawers 8 px from every edge.
- A market's drawer (Add and Edit, `pg_market_drawer_html()`) and Add programme (`#aprog_add`) set no height, so their phone sheet was Bootstrap's 30vh with two fields in sight. They set `--pg-drawer-height: 88vh` (`tests/panel_drawer_sheet_height_test.php`).
- Add reviewer, the note of Settle and Let it in, and "Send the decision e-mails" (`edit_application_program.php`) had the same fault: 95 px of Add reviewer and 74 px of the e-mails in sight at 390 x 844. They set 85, 70 and 88vh.

Related: docs/memory/ui/panel-drawer-default.md
