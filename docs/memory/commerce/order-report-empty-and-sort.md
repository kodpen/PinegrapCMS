---
name: order-report-empty-and-sort
description: Order Report: a period with no order says so in place of the table, a share of a zero whole is a dash, the sort choice "Name or date" (stored as alphabet)
module: order_report
---

## What does a period with no order show?
- The table frame keeps its head (levels, range, "0 orders") and holds one sentence in place of the table: "No orders in this period.", or "No orders match this report." when an order date filter replaces the date changer. Drawn as the OSS report's empty row (`text-center fg-secondary py-7`).
- Before, the table held only a Grand Total row printing 100.00% twice, where the customer, shipping, referral and OSS reports each said there was nothing (PR #PRNUM).

## How is a share of a zero whole printed?
- Every Orders % and Total % cell goes through `pg_order_report_share_text($part, $whole)`: a dash (—) when the whole is 0, never 100% or 0%. Seen on a period of free orders: the Grand Total's Total % read 100% of nothing (PR #PRNUM).

## What is the first sort choice called?
- "Name or date", stored value `alphabet` (unchanged). It keeps the level's own order: names A to Z, dates oldest first, as the query returns them. "Alphabetical" was wrong on a Year, Month or Day level (PR #PRNUM).
- Saved reports and the ready reports (`includes/fn/ready_reports.php`) keep `alphabet` and open in the same order. The choices and their sort keys: `pg_order_report_sort_options()`, `pg_order_report_sort_key()`; the Visitor Report still says "Alphabetical".

Related: docs/memory/commerce/order-report-screen.md, docs/memory/ui/look-sheet-report.md
