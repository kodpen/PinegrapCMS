---
name: list-view-export-values-rest
description: Typed number, money and date cells of the lists outside commerce and ERP in the Excel view export (VX6, #14448): server lists, the when cell, the lists printed whole, the cells that stay text
module: list_view_export
---

## How does a row give its values?
- `pg_list_cells_export($cells, $figures)` (`includes/fn/list_paging.php`): key => array(type, value) at once; a key the row lacks is skipped, `false` keeps the shown text. `pg_list_export_time()` reads 0 or NULL as unknown (an empty cell).
- A row function that reads the database has a pure figures function beside it: `pg_page_list_export_figures()`, `pg_user_list_export_figures()`, `pg_contact_list_export_figures()` (list and Hot Contacts rows), `pg_mail_queue_list_export_figures()` (both queues).
- `pg_list_table_when_cell()` types its moment itself, so every list printed whole that shows a moment with it (Visitor Reports, Campaign Profiles, Contact Groups, zones, boxes, 404 log, …) writes the moment without "by <user>".

## Which server lists are typed?
- All Pages: SEO (the score; not scored keeps "—"), Impact, Last Modified. All Users: Last Modified, Last Online ("[Never]" stays). All Contacts: Score, Last Modified; Hot Contacts: Score, Last visit.
- Submitted Forms: Submitted, Last Modified, Helpful: Yes and No (none is an empty cell). Content Review: Review by (a date; with none the state's words stay), Last published, Views in 30 days.
- Site Log: Time. Audit Trail: Date. Firewall log: Time (the first hit), Hits, Score.
- Mail and SMS queues: Attempts, Created, Next attempt or sent (a moment; "On the next run" and "Expired" stay), #. Message sends: Date.
- Customer rhythm: Expected 12 months as money, Chance (per cent), Orders, Own interval as numbers; Last order and Next due day as dates.
- `tests/list_view_export_values_all_test.php` holds every server list to it.

## Which lists printed whole are typed?
- Campaigns: Send Time. Courses: Lessons, Learners, Completed. A course's learners: Enrolled and Completed as dates, Lessons done.
- 404 log: Requests, Search engines (0 where a dash shows). Contact Groups: Members. Backups: Last Modified.
- Shipping methods: the rates as money (a variable base rate stays text), Handling, Transit, Last Modified. Zones: the rates. Boxes: Cost. Tax zones: the rate in per cent. Currencies: the exchange rate. Countries: the transit adjustment. Referral sources, fields: the order or position. Page styles: Folders, Pages.
- Short links: Created, Last Modified. Arrival dates: the stored days. Comments: Scheduled. Workspace tables: Rows, Columns, Expires. Duplicate products: as All Products.
- Auto dialogs, volunteer programmes, pick waves, queue places, markets, supplier feeds, application programs, database tables, DNS records: their counts.

## Which cells keep their text?
- A size with its unit (backups, design files, database tables' Size and Free): the unit is only in the cell. A box's measures: shown in the site's units.
- Two figures in one cell ("2 of 3" desks, a programme's week), a label (an auto dialog's size and frequency), a feed's interval with its unit.
- A contact's orders' Total: an order may be charged in another currency and the screen does not read it.
- Bookings has no number, money or date column. ERP stock, stock plan, stock minimums and account prices are not typed yet.

Related: docs/memory/ui/list-view-excel-export.md, docs/memory/ui/list-view-export-core.md, docs/memory/ui/list-view-export-values-commerce.md, docs/memory/ui/list-view-export-erp-values.md
