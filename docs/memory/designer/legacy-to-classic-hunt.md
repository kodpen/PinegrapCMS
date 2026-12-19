---
name: legacy-to-classic-hunt
description: Bug hunt of Back to classic (2026-12-18): the two faults fixed, what read clean, what was left
module: legacy_to_classic
---

## What was fixed?
- A page added to a moved design later (made in the editor, or File manager → Duplicate of a moved page) went "back" to the classic style its header component came from, with no regions of its own, so it showed empty on the site. A design whose run kept records now reads only them (`pg_ltc_page_origin()`, `pg_ltc_recorded_designs()`); the page is listed "It came from no classic style, so it stays in the design."
- When the History revision could not be written (a failed INSERT, no `page_revisions` table), the tree was still taken off the page and lost. The page now stays, with "Its design could not be kept in its History, so it stays in the design." (`pg_ltc_tree_kept()`).

## What read clean?
- The frame categories (`classic_style:<id>`, `classic_style:<id>:top:<n>` / `bottom:<n>`) match `pg_classic_style_frame_split()`'s keys.
- Run reports are named `Ymd-His-…`, so `sort()` is oldest first and a later run's record wins.
- A style deleted, renamed or made a design since: the name is read live, the refusal "Its classic style is gone or is a design now."
- Run twice, or one page then all: the UPDATE is bound to `page_style = <design>`; a stale tab gets "No page went back."
- Rights: the screen needs the designer area (role 0 or 1) and `pg_ltc_back()` refuses role 2 and up.
- A running move (either kind, `pg_lbs_moves_running()`) disables the buttons and refuses the POST.
- The folder target: the move never changes `folder_style`, so a folder page goes back to 0 while its folder still gives the style.
- Turkish strings of the card read right.

## What was left?
- No time budget in `pg_ltc_back()`: about ten queries a page, so a design of a few hundred pages stays well inside 30 s; thousands were not measured.
- The card's read selects every listed page's `page_tree_json`; only a pre-record design decodes it.
