---
name: erp-stock-shortage-message
description: A return or a cancel that takes goods out of the stock says, per product, how many pieces the stock no longer held and names Stock counts; the stock is not corrected by itself (#18859)
module: stock_locations
---

## What does the screen say?
- A purchase invoice of 10 is returned or cancelled after 3 were sold: the stock gives 7 and stops at 0. The document's page then shows a warning for each such product: "3 of 10 pieces were already sold, 7 were taken from the stock."
- With stock locations the goods leave the default location, and the missing pieces may stand at another one: "3 of 10 pieces were no longer at Warehouse, 7 were taken from the stock there."
- Last comes what to do: entering the goods again on a new invoice makes the stock too high by those pieces; a stock count corrects it (link to Stock counts). An undone make says it of entering the make again. A make just saved, whose ingredient was sold in the same moment, stands: it asks to count those goods and names no invoice (#23323). `$after` of `erp_stock_shortage_texts()` chooses the line.
- Several lines of one product are added up; a bundle names its components. A cancelled customer return and an undone make, which take goods out too, say the same.

## What does it not do?
- No extra move, nothing taken off the next purchase: the software cannot know which later purchase is the correction (architect, `workflow/decisions-made-product-317.md`).
- Before, nothing was said: stock 10, 3 sold, returned whole, entered again, and the stock stood at 10 instead of 7 without a word.

## What does a sales invoice say when the stock no longer holds its goods? (#20276)
- A draft (typed, or made from a quote) warns while it is open: "This draft sells 1 × Used camera, the stock holds 0." (`erp_stock_draft_short_warnings()`); once issued, the document's page says what the stock gave (`erp_stock_sale_short_warnings()`). Both name Stock counts, and the location counted when there are any.
- It refuses nothing: the goods may be in the shop and the count wrong. Left out: an order's invoice, untracked products, products on back order, parts of a unit. A bundle is counted by its parts, added to lines of the same product (#22670): a set quoted while its machine was here said nothing on the draft once it was sold.
- Before, a piece quoted to one customer and sold meanwhile on the site or at the counter was invoiced a second time without a word ("−1, stock now 0"). The API and a repeating invoice still say nothing.

## Where is the figure from?
- `erp_stock_apply_pending()` notes for each move what it asked of the count and what it changed (`erp_stock_changed()`, kept for the request only, no column). `erp_stock_shortages()` reads it, `erp_stock_shortage_warnings()` words it.
- A move another request applied first is not in the note, so nothing is said for it.
- Shown by `add_erp_return.php`, the cancel of `edit_erp_invoice.php` and the undo of a make (`erp_make.php`: `erp_make_undo()` answers the rows as `short`) and a new make (`add_erp_make.php`: `short` of `erp_make_save()`). An order's invoice moves no count, so the order's own cancel has nothing to say. The site API does not say it.

Tests: `tests/erp_stock_shortage_test.php`.

Related: docs/memory/erp/erp-stock-measure-notice.md, docs/memory/erp/erp-stock-undo.md, docs/memory/erp/erp-stock-moves-and-cost.md, docs/memory/erp/erp-stock-count.md
