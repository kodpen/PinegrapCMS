---
name: order-line-proofs-widget
description: The proofs card of the designed order page: the list order.proofs, its tokens and flag, who sees it, and how a shop with a saved design adds it from the palette
module: widgets_parts, widgets_lists_order
---

## What does the designed order page show of the proofs?
- The list "Proofs of the order" (`order.proofs`, a row a version, line by line, the newest first; an item that waits for its first proof is one row without a version) inside the card "Proofs", which stands only with the condition "The order has proofs, or waits for one" (`has_proofs`).
- The card: product, version and day sent, a badge by status (`__proof_status eq`), the file, the shop's note, the buyer's answer, and on the newest version the button to `proof.php` (`__proof_page_url`).
- `pg_sw_part_order_proofs()` (`widgets_parts.php`) and its twin `_sdPartOrderProofs()` in the editor; rows by `pg_sw_list_order_proof_rows()` from `pg_order_proof_buyer_rows()`, as the classic page.

## Who sees it, and what does it cost?
- The order's account, signed in; not a guest who has just ordered, not the receipt e-mail. With the shop off the rows stay and the button goes.
- The rows are read only when the design names `order.proofs` or `has_proofs`; another design makes no query more.

## How does a shop with a saved design get it?
- A saved design does not change: unlike the returns card, this one is no tail part (`pg_sw_default_tail_parts()`), so the page shows no proofs until it is placed. The buyer still has the mail's link.
- In the visual editor open the order page and drag "Proofs of the order" from the palette's "Lists in a record" into the Order View widget, outside its items list; it lands as the whole card. Save.
- A new Order View opens with it under "Returns". A classic order page turned into design elements gets it at its end (`pg_layout_convert()`), as the classic page writes the block after its layout.

Tests: `tests/widget_default_parts_proofs_test.php`.

Related: docs/memory/commerce/order-line-proofs-buyer.md, docs/memory/designer/widget-lists-order.md, docs/memory/designer/widget-default-parts-returns.md
