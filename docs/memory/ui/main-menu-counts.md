---
name: main-menu-counts
description: Every count the main menu draws in one place: which row, red pill or quiet count, what it counts, the function, its hover sentence and the entry it opens
module: output
---

## Which rows carry a count?
- Only these; a count on another row (Calendars, Visitors, Users) is the owner's to ask for. Owner (2026-11-28, `workflow/decisions-made-panel-20.md`): red for what waits for the person, quiet for what only informs.

| Row (slot) | Kind | Counts | Function | Hover | Entry |
|---|---|---|---|---|---|
| Forms (5) | red | unread "A custom form was submitted" bell rows the person may open | `pg_form_unread_menu_count()` | "{var:1} unread submission(s)" | Unread |
| Communication (9), Incoming e-mail (27) | red | unread e-mail conversations | `pg_messages_mail_unread()` | "{var:1} unread e-mail conversation(s)" | none |
| Orders (10) | red | orders "To ship", every period | `pg_order_to_ship_menu_count()` | "{var:1} order(s) to ship" | To ship |
| Products (11) | quiet, warning dot | products out of stock | `pg_product_out_of_stock_menu_count()` | "{var:1} product(s) out of stock" | Out of stock |
| ERP (22) | red | sales invoices past due | `pg_erp_overdue_badge_count()` | "{var:1} document(s) past due" | Overdue |
| Workspace (23) | red | notifications the list places, direct messages, chat | `ws_notice_count()` + direct + chat | "{var:1} new item(s) for you" | the list (`workspace/workspace-notice-places.md`) |
| Automation flows (26) | quiet, green pulsing dot | flows with a run running or waiting | `ws_flows_running_count()` | "{var:1} flow(s) running now" | none (one screen) |

## How is each kind drawn?
- Red: `pg_menu_count_badge()` (`includes/fn/output.php`), `.pg-menu-badge`, over 99 shows "99+". Quiet: `pg_menu_live_count($count, $title, $tone)`, the number in `--pg-fg-2` with a dot; `'warning'` gives the still warning dot (`.pg-menu-live-warning`), the default the green pulse. Zero draws nothing.
- A row asks with `badge`/`badge_title` or `live`/`live_title`/`live_tone` in `$menu_items[<slot>]`. On the rail the pill or the dot sits on the tile's corner.
- The entry that opens the filtered list carries the same pill or count and shows only while the count is above zero; Out of stock is always there.

## When is a count read?
- Once a page, only inside the row's own gate, so a person sees a count only for a list they may open. Orders, Forms and Products keep theirs in the session for 60 seconds (`menu_counts.*`); the others are counted on each page, all with one `COUNT`, never a query over a whole large table (`visitors/`).
- A count calls only functions of files `functions.php` loads, or `require_once`s its file first (`main-menu-products-out-of-stock.md`).
- A count asks the rule of the list its entry opens, never a looser copy. The ERP count (`pg_erp_overdue_badge_sql()`) counts what Invoices › Overdue shows (`erp_aging_invoices()`): issued by today, past due, and still owed after payments and live returns. Before #12484 an invoice returned in full, which stays issued (`erp_invoice_refresh_paid()`), was counted and not listed.

## Where is each one told in detail?
- Forms: `main-menu-forms-unread.md`. Orders: `commerce/orders-list-quick-filters.md`. Products: `main-menu-products-out-of-stock.md`. E-mail: `main-menu-mail-row.md`. Workspace: `workspace/workspace-notice-places.md`, `notifications-one-inbox.md`. Flows: `main-menu-automation-flows-row.md`.

## How was the menu checked at the close?
- 2026-11-28 (#12355), on a `setup_sandbox.sh` instance with five products out of stock: All Orders and Products with the menu expanded and mini at 1440 and 1024 px and the drawer at 390 px, light and dark, by Playwright (`shoot.js` has no 1024 px viewport). The open row's filled tile (`main-menu-open-row.md`) and the Products quiet count read in both themes, no script error. The sandbox had no order to ship, so the red pill was not seen there.

Related: docs/memory/ui/main-menu-overview.md, docs/memory/ui/main-menu-open-row.md, docs/memory/workflow/decisions-made-panel-20.md
