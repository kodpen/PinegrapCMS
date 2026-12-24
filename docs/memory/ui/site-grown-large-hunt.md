---
name: site-grown-large-hunt
description: Bug hunt of a site grown large (2026-12-24): 20,000 products, 120,000 orders, 60,000 contacts; time, queries and memory of the shop, panel lists, reports, Workspace and scheduled job
---

## What does a site with this many records use every day?
- The shop's list, filters, search, product page and cart; the dashboard; the lists of products, orders, contacts, files, forms and mail with their search, sort, last page and export; a change on 500 rows; the reports of a month and a year; the ERP lists; the Workspace's channel, search and unread counts; the scheduled job; the backup's first step.
- A page is looked at when it takes over two seconds, needs over 128 MB, or stops at a number without saying so.

Related: docs/memory/erp/erp-long-lists-hunt.md, docs/memory/ui/many-rows-one-action-hunt.md, docs/memory/ui/list-search-paging-hunt.md
