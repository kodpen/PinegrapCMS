---
name: phone-walk-2026-12-04
description: The walk of the main menu's 157 screens at 360 px (2026-12-04): what piles (the screen toolbar on 72), the tables, the issue holding each fault, what is left to walk
---

## What was walked, and how?
- The 157 addresses of the main menu, on a sandbox at 360 x 740 px, dark, with sample records, for the rule of `ui/phone-bars-one-row.md` (owner, agent channel poll 32).
- A script counted, for each bar of buttons under the name, the rows its visible controls take and its height, and the page's width; a second pass measured every table (its width, the frame that scrolls it, cells whose text leaves them).
- A screen opened by a record (an edit screen, a view of one order) and the Workspace's views were not walked: only what the menu opens.

## What piles?
- 76 of the 157 screens have a bar of three rows or more; on 72 it is the shared screen toolbar (`.pg-toolbar`), every part on a line of its own.
- The tallest: Forms 9 rows, 395 px (the first record 554 px down); Contacts 7 rows; Sends and Mail queue 6; Offers 6; Orders, Products, Campaigns, Short Links, Key Codes 5.
- 121 screen files draw the bar through `pg_screen_toolbar()`, 45 write it by hand; 14 of the hand-written ones pile.
- No screen but Design examples (373 px, a slide thumbnail row) is wider than the phone.

## What about the tables?
- A list on the table driver is cards below 768 px (`ui/list-table-phone.md`) and fits. Its faults: a table inside a card (the Audit trail's Changes) gets 158 px and its cells overlap; the selection bar's tools wrap into a third row at a larger text size.
- No plain table is cut off. 24 plain tables on 16 screens are wider than the phone and scroll sideways inside their frame: the visitor, referral, shipping, carrier and lead source reports (up to 18 columns, 1979 px), Sessions, the Performance log, the Accessibility report, the Privacy centre, Add Product Group, the barcode stock screens, the calendar's month grid (745 px, three of seven days show). They were left as they are: nothing was asked of the owner about them.

## Which issue holds what?
| Issue | Part |
|---|---|
| #13283 | the shared screen toolbar: two rows that never wrap; the others wait for its classes |
| #13285 | hand-written bars: Forms, Contacts, Mail queue, Users, Auto Dialogs, Accessibility report, Database engine |
| #13286 | hand-written bars: Offers, Orders, Products, Key Codes, Returns; the Orders status tabs |
| #13287 | File Manager and Catalogue Manager |
| #13284 | the back arrow on the screen's name line, panel and Workspace |
| #13279 | the Flows editor's bar |
| #13289 | the list table: a table inside a card, the selection bar |
| #13290 | All Calendars: the card head of four rows |
| #13291 | Application Access: a card head's description beside its title |
- Filed the same day from the owner's own phone, before the walk: #13263 (the Workspace writing box), #13269 (the menu drawer's foot and back button), #13273 (the top bar).

## What is left to walk?
- The Workspace's views (Board, Tasks, Notes, Files, Data, a channel, a direct message) and the screens a record opens. The Workspace's rounder look (`workspace/workspace-rounder-look-drawing.md`) redraws several of them: a view it rebuilds is checked against its drawing, not filed twice.
- This file is deleted when its issues are closed and the rest is walked; each fix corrects the memory of its own part.

Related: docs/memory/ui/phone-bars-one-row.md, docs/memory/ui/admin-screen-toolbar-rules.md, docs/memory/ui/list-table-phone.md
