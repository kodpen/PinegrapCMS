---
name: two-tabs-orders-export
description: Commerce > Orders in two browser tabs: Export, the summary, the links and the filters go on from the filters their own tab shows (list_tab); an export whose filters are no longer known is refused
module: order_page_list, list_tab
---

## Which orders does Export take with two tabs open?
- The ones its own tab shows. The page prints the key of its filters (`pg_list_tab_keep('view_orders', …)`), its forms and links send it back as `list_tab`, and `view_orders.php` puts that copy in place before anything reads the filters.
- Symptom before (#18138): Single file, Multiple files and Export to Excel wrote the orders of the filter opened last in any tab and marked those Exported.

## What if the filters are no longer known?
- The export writes nothing, marks nothing and says "The filters of this list are no longer known, so nothing was changed. Check the list and try again." So does a page drawn before the key came. The screen itself opens with the filters picked last.

## Does the period of an export move at midnight?
- No. A default period is worked out anew on every opening, but an export and the summary read the period their page was drawn with (`pg_order_page_list_reads_tab()`).

## What about the next rows, the sort, quick edit and the bulk actions?
- The rows and a whole-list choice carry every filter in the list's parameters (`pg_order_page_list_state()`), so they never met the other tab. Quick edit writes one order by its id.
- After a bulk action the list opens again with its own tab's filters.

Related: docs/memory/ui/one-person-two-tabs-hunt.md, docs/memory/commerce/orders-paged-list.md
