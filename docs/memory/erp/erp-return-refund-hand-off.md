---
name: erp-return-refund-hand-off
description: View Return hands the refunded quantities to Return an Invoice through the session under a key (refund=…): reload, Back, a lost session, the old qty[…] address
---

## How do the refunded quantities reach the return invoice?
- After a refund View Return goes on to `add_erp_return.php?invoice_id=…&back_order=…&refund=<key>`. `erp_return_hand_off_keep()` keeps the quantities per invoice line in the session and gives the key; `erp_return_hand_off_read()` reads them for that invoice only.
- Before (#18544) the address carried `qty[<line>]=<n>` for every line, 15 to 20 characters each. A return of several hundred lines passed what a server takes (IIS 2,048 characters, Apache and nginx about 8 KB): its error page came after the money had gone back.
- View Order still builds the `qty[…]` address (#18544 stays open for it); it takes the same helper.

## What do reload and Back do?
- The refund is a post that ends in a redirect, so neither asks for it again. The quantities stay in the session after the form is drawn, and the key travels through the form, so a reload, Back and a refused save all show the refunded quantities again.
- Each refund has its own key: two refunds of one invoice in two tabs do not mix. The last `ERP_RETURN_HAND_OFFS_KEPT` are kept.

## What if the session no longer has them?
- The lines open empty with a warning, never with everything left on the invoice: that would credit goods whose money was not given back.

## Does an address with qty[…] still work?
- Yes, it is read as before. An address with neither opens with everything still returnable.

## What if the return form itself has more lines than max_input_vars?
- Its script sends the quantities as one field, `quantities_packed`; `lines_end` stands behind the lines, and a post without it was cut and is refused with nothing saved, as the invoice editor does (`erp-document-lines-one-field.md`).

Tests: `tests/erp_long_documents_test.php`.
