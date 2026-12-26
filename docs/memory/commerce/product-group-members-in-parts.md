---
name: product-group-members-in-parts
description: Edit Product Group opens with the rows of the first 100 members and saves only what was changed on the screen (#21493): the member_changes field, what a save without JavaScript does
module: product_group_members
---

## What was the symptom?
- A group of 5,000 products took 17 s to be usable in the browser (0.95 s and 8.5 MB from the server): the "Products and Child Product Groups to Include" card printed a row with its fields for every member, and the save took the posted rows as the whole membership (10,042 posted fields).
- Now 0.7 s, 0.07 s and 0.6 MB (20,000 products: 0.15 s and 1.0 MB, before 1.3 s and 33 MB). Measured on 25,000 products, MariaDB 10.11; on MySQL 8.4 the server's answer for 5,000 went from 0.66 s to 0.07 s (#21514).

## What does the screen carry?
- Up to 100 live members (`pg_product_group_members_limit()`) nothing changed: every row is drawn and the save reads the rows.
- Above that: the rows of the first 100 by place, every child group, and a list of all members `[id, stored place, name]` in a JSON script element. "Load More of This Group" brings the next 100; a search brings the members it finds. Both ask `get_unselected_products` with `member_ids`.
- `assets/js/product_group_members.js` keeps the place and tick of every member, with a row or not. The places shown, the count beside Chosen and a move (drag or arrow keys) go by all of them: a row dropped above another stands right before it among all members.
- Select/Deselect All, the chosen tags and Modify Selected act on the rows listed only; the Modify dialog says so.

## What does the save get?
- One field, `member_changes`: `{"out": [ids], "add": {id: place}, "places": {id: place}}`; the script takes the rows' own fields out of the post, so `max_input_vars` is not reached.
- `pg_product_group_members_apply()` turns it into the listed rows the save already knew, against the members stored now, before `pg_product_group_form_keep_unmoved()` ([[product-group-opened-earlier]]). A member not named keeps its row: place, featured mark, featured order, New on Date.
- A member taken out elsewhere is not linked again; one linked elsewhere keeps the place it got there; an id that is no product is not linked.
- A field that cannot be read refuses the save ("The changes of the products could not be read…") and changes no member. Never treat it as empty: the rows left out of the post would read as unticked.

## What without JavaScript, or from a tab opened before the update?
- `member_changes` is posted empty: only the drawn rows (`listed_product_ids`) are written. After a refused save every changed product is drawn, since only a drawn row can post its change again.
- An old tab posts no `member_changes` and lists every member: saved as before.

## What else writes members?
- Create Product Group, the API and MCP do not use these functions.

Tests: `tests/product_group_members_test.php`. Related: docs/memory/ui/product-group-shared-form.md
