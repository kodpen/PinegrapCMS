---
name: seventeen-fixes-together-walk
description: The seventeen fixes that landed on 29 December 2026 tried together on one sandbox before the release: which hold, what was mended beside them, what was not tried
---

## What was tried in the browser, and what does it say?
One sandbox with a shop, an ERP and a Workspace, Turkish panel; 1440 and 390 px where both are named. All seventeen hold.
- #23296, #23289, #23271: a cancelled counter sale, the refund window, the withdrawal of goods not sent on an offline order (1440, 390; the refund window in English too).
- #23282: the customer box of Create Order finds a contact by its account.
- #23249, #23294: several files on a task at once; a canvas on the board, the card, its cover and Files.
- #23274, #23298: labels, Undo of a new task (plain, handed over, repeating), Base Rate; five new-record drawers (1440, 390).
- #23222, #23240, #23270: a loop of 30 tasks warns; `4.0E-5` from Excel and CSV; Lowest, Highest and Fixed with a comma and a point, then as a visitor (1440, 390).
- #23291, #23276: the receipt after the account and the file are deleted; a guest's signature on the confirmation page and in the staff's mail (390); Stock Movements' heading.
- #23281: checkboxes by keyboard on the sign-in pages, a printed calendar, the reservation dot.
- #23279, #23263: two rows with one member ID; the send drawer with an empty field; two people deciding at once; a runner's place in another buyer's order erased with its submission; the Data table row on the erasure screen (1440, 390).
- #23280: the subject of a comment e-mail, by calling its function with both date orders.

## What was mended beside them (#23408)?
- A form's e-mail whose text the owner writes printed a signature's address, which opens to nobody who is not signed in: it says "Signed", as the views do since #23276.
- The erasure screen said Data tables "are not searched for the name or the address" right under the list #23279 fills with their rows.

## What looks like a fault and is not?
- The refund window names the event twice when the panel is in another language than the order was placed in: both are kept (`erp/erp-order-line-event-date.md`).

## What was not tried in a browser?
- `view_return.php`; a canvas made by a delegated run; the last hour of a juror's and a correction link; the record revision after CRLF; the booking answer's label; `/collect-dues` with dues. Their unit tests pass.
- The Turkish sentences of #23274 were read by test only.
