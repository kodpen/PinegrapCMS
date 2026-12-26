---
name: panel-lists-measured-large
description: How fast each panel list opens on a very large site, measured 2026-12-26 for the lists no one had measured: rows, seconds, what the slow ones wait for and their issue
---

## What was measured, and how?
- 141 list and report screens, the first opening as administrator, the server's answer alone. Sandbox: PHP 8.6, MariaDB 10.11.14 with a 128 MB buffer pool; on MySQL 8.4.6 only Content review and File Manager > Pages. Screens over one second: the median of three.
- The browser's time was taken for the pages over 4 MB and for File Manager, in one opening each.

## Which lists take more than two seconds?
| Screen | Rows | Server | What it waits for | Issue |
|---|---|---|---|---|
| ERP > Delivery Notes | 30,000 | 2.9 s, 43 MB, over 100 s in the browser | every row printed | #21386 |
| Duplicate Products | 20,000 | 2.6 s, 38 MB, 88 s in the browser | every row printed | #21388 |
| All Verified Shipping Addresses | 20,000 | 1.9 s, 30 MB, 54 s in the browser | every row printed | #21387 |
| Visitors, seven days | 350,000 content rows | 19 to 21 s | three groupings of `visitor_content_hourly` | #21392 |
| File Manager > Pages | 50,000 | 10.6 s, on MySQL 202 s, 41 MB | a query a page, the visits of all pages | #21390 |
| Content review, All | 50,000 | 2.0 s, on MySQL 409 s | the visits of all pages, on MySQL twice | #21389 |
| File Manager > Files | 60,000 | 3.2 s, 45 MB | every file sent | #21391 |

## Which take one to two seconds?
- Submitted Forms (100,000 forms) 1.8, Accessibility report (100,000 findings) 1.8, Privacy centre 1.8, Translations 1.7, finished campaigns (1,000 campaigns, 500,000 recipients) 1.6, Short Links with none 1.5 (it writes every page into a pick list, 4 MB), System Styles 1.5 (it counts the pages of each design), Database Engine 1.2.
- ERP > Profit and loss 2.5 s; its cost by product was known (`site-grown-large-hunt.md`).

## Which open in under half a second?
- Rows are those in the table; a list with a default period draws fewer. With 500,000 rows: Audit log, Firewall log, Stock history. With 30,000 to 100,000: Users, Gift Cards, Key Codes, Commissions, Bookings, Comments, Contacts, ERP Invoices, Cash and Expenses. With 5,000 to 15,000: Subscriptions, Returns, Delivery problems, Cart quotes, Quotes, Purchase orders, Cheques.
- Under one second: ERP Accounts (20,000), ERP stock (20,000, `erp/erp-stock-list-paging.md`), ERP audit (300,000).
- Automatic messages, Volunteers and Applications drew no row in this sandbox: not measured.

## Which trap did the sandbox hold?
- Comments that all sit on pages have the record id 0. MariaDB and MySQL then guess the index on `item_id` as worthless. Submitted Forms walked the newest comments for every form drawn and took 5 s; its query names the index since #21509 (`submitted-forms-large-site.md`). Seed both kinds, comments on pages and on records, before calling another list slow.

Related: docs/memory/ui/page-list-large-site.md, docs/memory/ui/site-grown-large-hunt.md, docs/memory/ui/speed-census-panel-content.md
