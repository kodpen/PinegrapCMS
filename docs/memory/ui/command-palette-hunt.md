---
name: command-palette-hunt
description: Bug hunt of the panel search box (Ctrl+K), PR #17100: the four faults fixed, what read clean, what was left
---

## What was fixed?
- Records under utf8mb4_unicode_ci missed I/ı: "yildiz" found no "Yıldız", "isik" no "Işık"; now `pg_panel_search_match_sql()`, the panel lists' rule (`command-palette-records.md`).
- The score read a mark as another letter: "cerez" scored "Çerez Politikası" 0 though SQL found it; now `fold_keyword_for_matching()` (`command-palette-ranking.md`).
- A failed request said only "An error occurred.", also for an ended session, a `null` answer threw, and the same text could not be sent again; now `pgPanelSearchFailText()` and `firstPageFailed()` (`command-palette-records.md`).
- A contact picture kept as an address was drawn after the site's path and hidden; now `pg_panel_search_picture()` (`command-palette-records.md`).

## What read clean?
- Chip gates against every screen's own gate (`pg_panel_search_chip_gates()`): each chip's screen admits its viewer. Record gates against each edit screen: pages/forms/files by edit folder, users below the role, menus/styles/regions for designers, short links and calendars for managers, bookings by `pg_booking_agenda_user_scope()`, contacts by group.
- Quote, `%`, `_` and backslash: `pg_list_like_pattern()` then `escape()`; Load More order (`pg_panel_search_compare()`), the `searchSeq` race, focus on Load More, AltGr in `pgCtrlShortcut()`, `t()` keys in the translate table.

## What was left?
- Products, orders, offers, calendars and forms are listed as records while their module (`ECOMMERCE`, `CALENDARS`, `FORMS`) is off, though the chips are hidden; their edit screens still open, so no refusal.
- A query of only `#` lists up to 100 newest orders (empty order number pattern).
- One letter runs every type's `LIKE '%x%'` (no index) after the 280 ms pause; a large shop's orders join is the slowest.
