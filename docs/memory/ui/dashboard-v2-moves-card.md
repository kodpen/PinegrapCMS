---
name: dashboard-v2-moves-card
description: The dashboard card "Content moves" (PR #23535): the one rule of what rose or fell that Visitors calls too, its order, who sees which record, its reads and their speed
---

## What does the card show?
- Three rising and three falling records of the last 30 days, articles and products together, each with its kind under its name ("Article · Blog", "Product"), its views and its change. "Open in Visitors" opens `visitors.php?tab=content&p=30d` at the content section.
- Card id `moves`, `includes/dashboard/v2/cards/moves.php`, drawn by `pgDash.renderers.moves`. It is in the card gallery under Visitors and in no preset, as Site search; the period is fixed, said beside the title.
- Drawing: "Pano kartı: İçerik hareketleri" in `ui/visitors-modern-drawing/content.html`.

## Where is the rule?
- `pg_content_move($now, $before, $is_new)`: a change of 25 % and 10 views at least; under 20 views before a record is left out, unless it was published in the period: then it is "New". The limits are the `PG_CONTENT_MOVE_*` constants.
- It is the only copy. A screen of Visitors loads the card's file (its gate is `PG_FUNCTIONS_DIR` alone): the Overview calls `pg_content_moves($user, $types, $limit)` for the 30 days; the Content tab gives the rows of its own period to `pg_content_moves_candidates()` and picks with the same functions.
- The earlier period stops at the hour the period has reached, as the other earlier figures of Visitors.

## In which order do the records stand?
- By the size of the change in percent; new ones have no percent and stand after the rising ones, most viewed first (`pg_content_moves_pick()`).

## Which records are named?
- The card asks the right to see Visitors. Articles are records of a collection's form, never of another form; products only where commerce is on.
- A user (role 3) sees an article in a folder they may edit, or one the site shows them on its record page; and a product or a product group that is enabled, unless they manage commerce. Others see all. A product group stands in the lists of Visitors, never on this card.
- What a person may not see is left out before the three are picked, so the lists stay full.
- One function holds the rule, `pg_content_named($user, array('form' => $ids, 'product' => $ids, 'product_group' => $ids))`: the ids named, by kind. The card and the Content tab of Visitors call it; a new list that names records does too, never a copy.
- For rows with `item_type` and `item_id` call `pg_content_named_lists(array('name' => $rows), $user)` once for all lists, before they are cut: it takes out what a user (role 3) is not told and leaves others' rows as they are.

## Is a product written by its name or its code?
- By its name (`short_description`), by its code when the name is empty: `pg_product_store_name()`, here and in `pg_visitor_label_content_rows()`, which labels every list of Visitors (PR #23781). The API's `label` keeps the code.

## How is it read?
- One grouped read of `visitor_content_hourly` on `idx_date_content`; then the moved records' forms and products in one read each, and the names of at most six rows. None a record; for a user (role 3) two reads of their rights and up to seven a form whose records they do not edit.
- The read groups by numbers (`item_type = 'product'`), not by the type's text: 0.35 s in place of 0.58 s.

## What does it cost?
- Sandbox, 690,000 hourly rows in 60 days, 3,000 articles and 2,000 products (2026-12-29, MariaDB): 8 queries at first and 4 after, 0.35 s; 14 and 6 for a user of role 3. With nine records: 9 queries, 4 ms. The answer is 1.5 KB.
- The first paint of the dashboard is the same with and without the card (50 to 60 ms, 512 KB); it comes with the cards' request, 0.09 s without it and 0.44 to 0.55 s with it.

Tests: `tests/dashboard_v2_moves_card_test.php`.

Related: docs/memory/visitors/visitors-content.md, docs/memory/visitors/visitors-large-site.md, docs/memory/ui/dashboard-v2-overview.md
