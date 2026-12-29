---
name: race-dues-stands-unwalked-hunt
description: Bug hunt (2026-12-29) of what the race, on-account, home visit, apartment block and fair hunts left unwalked: nine lines walked in the browser at 1440 and 390, four faults fixed, two left as issues
---

## What was walked, and with what result?
All on a sandbox in the browser at 1440 and 390, cards against a local stand-in of the payment service's test mode (#23263).

| Line | Result |
|---|---|
| 1. Results from a Data table, 300 runners: classes, equal times, one not finished, name search on a phone, a correction after publishing | One fault left: rows show through the pinned totals (#23275). Rest clean |
| 2. Shirt size swapped after the entry: order, start list, packing slip, stock | Clean |
| 3. Thank-you mail to the finishers alone; erasure of a runner who is not the buyer | Mail clean. Erasure: fixed (1) |
| 4. Entry by the API with the site's form questions | Clean |
| 5. A firm's order over its limit on the site, by a quote, a counter sale and the API; limit raised, sent again | One fault left: the counter sale's search does not find an account linked to a contact by its title (#23278). Rest clean |
| 6. Bank line in another currency than the document: matched, in part, taken back | Clean |
| 7. Home visit by card, refunded in part and whole; estimate refused, then a new version accepted; texts in Sends | Clean |
| 8. Dues by card: two in one payment, a refused second month, invoice and books; yearly meeting: invitation with an answer, the vote | Fixed (2), (3). Meeting clean |
| 9. Stand paid by card, refused twice then paid; eighty stands, two people deciding | Fixed (4). Rest clean |

## What was fixed?
1. A runner erased from the contacts stayed in the places an order keeps: `core/privacy-order-places.md`.
2. The classic starter's drawn check boxes (`label.check-box`, `data/backups/english_default/files/scripts.js`) took the space bar's tick back: no product and no terms could be ticked by keyboard. The label now follows the box's `change` (the same lines as #23281). A box ticked from the start was already drawn ticked, by "set checkbox defaults on page load". Running sites keep their own `scripts.js`.
3. "Your order was received." of the last order stood over the next order's "Your card was declined.": it names the order now, `commerce/cart-names-completed-order.md`.
4. Of two people saving decisions at the same moment the second wrote over the first: `core/application-review-decisions.md`.

## What looks like a fault and is not?
- One vote is kept for each account, not each flat: there is no voting module. One account a flat, or a form answered once per member.
- A form's fee is asked on a designed page alone; a classic form page has no payment step.
- A stand's order gets no invoice by itself when the form fills no contact and no walk-in account is named: the Site Log says so.
- The decisions list names an application by its code, not by the firm.
- A form sent within about four seconds of being opened is refused (spam check): scripts have to wait.

## Tested?
- `tests/privacy_order_places_test.php`, `starter_checkbox_keyboard_test.php`, `completed_order_line_test.php`, `application_decide_shown_test.php`.
- Two decisions sent at once, three times: each application went to one person and the other was told; the letters pressed by both at once reached each firm once.

Related: docs/memory/core/privacy-order-places.md, docs/memory/core/application-review-decisions.md, docs/memory/commerce/cart-names-completed-order.md
