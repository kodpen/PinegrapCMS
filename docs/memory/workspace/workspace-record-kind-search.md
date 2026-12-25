---
name: workspace-record-kind-search
description: The ten record kinds the panel's Ctrl+K box and the Workspace's search both find: one list of columns and addresses (ws_record_kinds()), one scope (ws_record_search_scope()), what each role finds
---

## Where is it said how a kind is searched?
- In `ws_record_kinds()` (includes/workspace/refs.php), the parts `address` and `search` of order, product, product_group, offer, contact, user_account, form, booking, file and page. `search`: `from` and `id`, `title` (what the panel ranks by), `names` (folded), `exact` (numbers, SKUs, e-mail), `people` (first and last name pairs; a query with a space asks the two joined), `number` (a whole number typed is the id too), `sort` (the Workspace's order).
- `by`: a condition of the kind's own. A product is found by `pg_product_search_sql()` (MPN, GTIN and barcode too), so its `names` and `exact` are empty; an order also by what it carries (`order-search-own-address.md`).
- `ws_record_search_where($kind, $query, $match)` makes the condition; `$match` is the caller's own fold: `pg_panel_search_match_sql()` in the panel (only on a Turkish panel), `ws_ref_search_like_sql()` in the Workspace (always).
- `ws_record_address($kind, $id, $base)` gives the record's screen: to the panel's results (`pg_panel_search_address()`, sent as `url`) and to the tags (`ws_refs_resolve()`).
- A new column, or a moved screen, is changed there only. Pinned by `tests/search_shared_record_kinds_test.php`.

## Which records may a reader find?
- `ws_record_search_scope($kind, $reader)`, the panel's rule for both boxes: only what the record's screen would open.
- user_account: accounts of a lower role than the reader's (an administrator: every one; role 3: none). Before, a manager or designer found every account in the Workspace, an administrator's as a line with no link.
- page, file: role 3 by the folders they may edit; nothing in the Recycle Bin. file: design files for roles 0-1 only, no document the ERP keeps, no volunteer's document; the Workspace also leaves its own folder's branch out (`ws_ref_file_search_where()`).
- contact: role 3 by their contact groups. form (a submission): role 3 by the form page's folder. booking: the agenda's scope, no held one. order: no incomplete one. product, product_group: none in the Recycle Bin.
- Nothing of a feature switched off in Site Settings: `module` of the kind, `ws_record_module_on()` in both boxes; the panel's form pages and calendars by the chips' gates (#17962). Bookings go with Calendars, as in the menu. Their tags still resolve.
- The right to the kind (`ws_ref_types()`, the panel's `$can_…`) is asked before.
- The # list, the pickers of record columns and the API's `GET /workspace/search` ask `ws_ref_search()`, so they follow.

## What does a tag already written do?
- It resolves as before: `ws_refs_resolve()` has its own, wider rules. So a design file, a file of a public folder and an administrator's account still show in a message, though the search no longer offers them.
- A tag of a page or a file opens the page or the file itself, not the screen in `address`.

## What is "form"?
- Two records. The registry's `form` is a submission. The panel's result `form` is a form page: the kind `page` with `pg_form_page_sql()`.

## In which order does a number typed come?
- Both boxes: the record whose title is that number, then those starting with it. `#1045` is read as 1045. In the Workspace the record with that id follows; in the panel it stands last, its name not holding the number.

## And the kinds only the panel's box finds?
- Menus, calendars, campaign profiles, styles, regions and short links: `ws_panel_record_kinds()`, `ui/command-palette-own-kinds.md`. The Workspace offers none of them.

Related: docs/memory/workspace/workspace-record-kind-registry.md, docs/memory/ui/command-palette-records.md, docs/memory/ui/command-palette-own-kinds.md, docs/memory/ui/search-boxes-merge-proposal.md
