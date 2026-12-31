---
name: my-invoices-starter-row
description: The document row of the My Invoices widget's starter layout on a phone and a tablet, why its amounts fill the line, and which pages have it
module: widgets_account
---

## Why do the amounts of a document stand at the row's end on a phone?
- The row wraps (`flex-wrap`), and its "Amounts" box has `flex-grow-1 text-end`: under the document it takes the whole line, beside the document it looks as it would without `flex-grow-1`.
- With `text-end` alone a wrapped box is as wide as its longest line and stands at the left, so the amounts of each row ended at another place: every row at 375 px, and at 768 px only an invoice of several orders, whose numbers make the row longer.
- A box of a starter layout that ends its text in a wrapping row needs both classes.

## Which pages have it?
- A newly placed widget and a newly installed design template: every shipped template builds this widget from the starter, none holds a copy of the row.
- A page that already has the widget keeps the row it was saved with, and nothing is added while it is drawn. There the class is given to the "Amounts" box in the designer.

Test: `tests/widget_starters_test.php`.

Related: docs/memory/designer/system-widget-change-checklist.md, docs/memory/commerce/my-account-phone-hunt.md
