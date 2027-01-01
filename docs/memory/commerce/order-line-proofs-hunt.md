---
name: order-line-proofs-hunt
description: Bug hunt of an order line's proof (#22447, 2026-12-28), from the shop's upload to the buyer's answer, the reminder and the hold on shipping; what was fixed, what read clean, what was left
module: order_proofs, order_proofs_buyer, order_proofs_mail, order_proofs_reminder, order_proof_panel, order_proof_ship
---

## What was walked?
- A print shop on a sandbox: orders of an account, of a guest and without an address, each with two lines of business cards; three versions, a 40-page PDF, a picture with a transparent ground, Turkish names; View Order, the mails, `proof.php` and the account's order page, at 390 px dark and 1,440 px light.

## Why did the buyer see no proof on the mail's page?
- Every file opened by the signed link answered 500 (a broken picture, an empty viewer, a dead "Open the file"): `pg_order_proof_link_token()` asks `pg_privacy_order_erased()`, and `get_file.php` runs without `functions.php`. The function now loads `privacy.php` itself. Staff and the order's account were let in before the link was asked, so only they saw the file.
- What a file rule (`pg_file_open()`) calls loads its own modules. The test helpers' stand-ins hid it; `test_file_open_proof_by_the_link_of_the_mail` runs without them.

## Which file is refused as a proof?
- A HEIC photo, by its name or its bytes, uploaded, picked from Files or sent over the API: the page draws `image.jpg` as a picture and most browsers show nothing of it (`platform/heic-photo-refused.md`).

## What does a cancelled order say of its proofs?
- A line that was to get a proof or waited for the answer reads "Closed" (`pg_order_proof_state_shown()`) on View Order, both order pages and the storefront API's `state_label`; `state` stays. The link is "See the proof", and `proof.php` promises no piece, version or mail. Before, the buyer was asked to "Look at the proof and answer" on a page that took none.

## What does a line refunded or returned in full say?
- The same, with "This item was refunded in full, so its proofs are closed." (`commerce/order-line-proofs-refunded-line.md`, #22452). Before, the buyer could approve what had been paid back.

## Who hears of an answer?
- The bell too, once an answer (`commerce/order-line-proofs-bell.md`, #22453). Before, only a mail went, and none where no Commerce e-mail address was set.

## Who answered, once the person is erased?
- View Order says "Buyer", or the member of staff's name, where the erasure emptied the name. Before, the line began with a blank.

## What read clean?
- Tried: an old mail after a new version; Enter in the name box; changes without words; a double press; a colleague's second answer; the unsigned address (sign-in, then back); another customer's line (404); two reminders and no third; approval by telephone, with and without an address.
- Tried: "Mark as shipped", a shipped quantity and a tracking number are refused while a line waits; the other line goes first with 0 typed; a reason ships it and is logged.
- Read, not run: both APIs, the designed order page's card, labels, waves, Pack, ShipWorks, erasure.

## What was left?
- Two lines of one product are told apart by size and typed text since 2027-01-01 (`commerce/order-line-sizes-apart.md`). The buyer reads the stored file name (`card[1].pdf`), staff the name it was sent with.
- "Approve" is taken with words in "What should be changed?"; the shop reads them in its mail.
- German, French and Spanish lack 91 of the proof's 117 texts (2026-12-28), so that page and those mails read English there until the packs' top-up (`release/version-cut-language-packs.md`).

Tests: `tests/file_open_test.php`, `tests/order_proof_panel_test.php`, `tests/order_proofs_buyer_test.php`.

Related: docs/memory/commerce/order-line-proofs.md, docs/memory/commerce/print-shop-files-hunt.md
