---
name: cart-hundred-lines
description: Why a classic cart of a hundred lines with product forms was slow, what is read and written once now (cart_form_reads.php, liveform prepare()), sandbox figures before and after
module: cart_form_reads
---

## What made a cart of a hundred lines slow?
- Only the product forms (#18424, PR #18687). 100 lines, a form of four fields, three units each: 3.4 to 3.9 s a load on the sandbox, 4.4 MB. The same lines without forms: under 0.2 s.
- Four fifths of it was `liveform::prepare()`: it searched the whole page again for every field, so the time grew with fields times page size.
- The rest was queries, asked line by line: the fields of a product, their options, the saved answers of each unit, the gift card details.

## How is it now?
- The same load takes 0.17 s, saving a changed quantity 0.16 s (it was 0.5 s), an express order page of the same order 0.4 s (it was 3.9 s).
- `prepare()` puts each filled tag where it was found and builds the page once per kind of field. Do not bring back a `str_replace()` on the whole content inside its loops.
- `includes/fn/cart_form_reads.php` reads the forms of all lines of a recipient together, and stores the answers of a line with one INSERT (cut at 200 rows or 250,000 bytes).

## Can a kept value be stale after a change in the same request?
- No: the module keeps nothing between calls. The page reads after the update has been written, and `shopping_cart.php` reads only the form fields, which an update does not change.

## Is the page still large?
- Yes, 4.4 MB for that cart: every unit has its own form fields. Nothing was taken out of the page.

## Is the designed Cart widget slow too?
- No: 0.2 s for the same 100 lines with forms, 0.08 s without. It never calls `prepare()`; the forms of its lines are read together (`order-pages-query-count.md`).

Related: docs/memory/commerce/order-hundred-lines-hunt.md
