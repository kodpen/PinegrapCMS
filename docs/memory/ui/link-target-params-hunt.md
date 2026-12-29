---
name: link-target-params-hunt
description: Links that opened a list on its kept filter or sent a parameter nobody read; the addresses that set every filter, New Page, Create New Form, Import ZIP, what was tried (#23478)
---

## What makes a link open something else than it says?
- A list keeps its filters in the session, so a link that names one filter keeps the others (search, group, dates). A link that promises rows sets every filter the list keeps, or empties them.
- A parameter the target never reads is dropped without a word. The page, file and other driver lists read no search from the address (`view_pages.php?query=` shows every page).

## Which address opens the whole of what is promised?
- Orders: add `reset=true` (the menu's four entries do). `markMenuCurrent()` leaves `reset` out when it looks for the current entry. "All Orders" of a closed shop stays plain: its row takes its address from it.
- Contacts: `filter=…&advanced_filters=false&contact_group=&query=`; an empty `contact_group` is every group.
- Comments: `view_comments.php?verified=&questions=`; the bare address keeps the last filter.
- Returns: `?status=open` or `?status=all`. The menu's "Returns" stays plain and remembers.
- Products: `?mode=products&filter=all_products`; a new product was hidden behind a kept "out of stock".
- Submitted Forms: `pg_form_pages_list_url()` (`includes/fn/form_visitor.php`) sets every filter for one or more form pages and a span of last changes: after Create, "Open Forms" in the recycle bin, the SEO card's Records row. `?custom_form=` alone kept the search, the dates and "unread".
- Calendar events: `edit_calendar.php?id=` (recent changes sent another name).

## What else was fixed?
- File Manager > New > New Page: `add_page.php?folder=<id>&send_to=…`; the folder is chosen when the user may edit it and it is not the Workspace's, Cancel and the breadcrumb go back by `pg_send_to_url()`, and a refused save keeps them.
- Designer "Create New Form": `add_page.php?preset_type=custom+form` opens on that type, through `pg_page_form_redraw_type()`, so a type the user may not set stays Standard.
- Import ZIP File from its own screen ends in the folder it made (`view_folders.php?folder=<id>`), which prints the page list's notices too.
- "Stock history" in the E-Commerce settings is drawn only for `pg_stock_moves_user_may()`: with e-commerce off it led to Access denied.

## What was tried and is no fault?
- Menu, dashboard and settings links of ten kinds of user, with features on and off: only Stock history was refused.
- Links and redirects of the panel, the Workspace, the mails and the site's pages, split into file and parameters and held against what the target reads. A script for it gave too many false alarms to be a test.

## How is it tested?
- `tests/link_opens_what_it_says_test.php`, `tests/dashboard_v2_figures_test.php`.

Related: docs/memory/ui/dashboard-card-figures.md, docs/memory/ui/main-menu-panels.md
