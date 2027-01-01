---
name: erased-public-addresses
description: After an erasure no address opens the person's papers without a sign-in: invoice, quote, cart quote, approval, tickets, proofs; how each is taken out of use, what a new link does, how they are counted
module: privacy_public_addresses
---

## What is the rule? (architect, 2026-12-25)
- An erasure takes out of use every address that opens a paper of the person without a sign-in. The old address answers as any wrong one and says nothing more. The paper stays for the staff; a new address they make later for it works.
- The dry run and the result count them ("Addresses that open their papers without signing in"), and so does the audit line (`deleted.public_addresses`); no address stands in either.

## Which are they (`includes/fn/privacy_public_addresses.php`)?
- An invoice's public address: `erp_invoice_public_link_revoke()`, the button "Take the address back". A return has none.
- A quote's guest links, used ones too: `erp_quote_link_drop()`.
- A cart quote's link and an approval guest's link: a new hash nobody holds.
- An order's tickets page and the proofs of its lines: worked out from the order, nothing is stored. `pg_privacy_order_erased()` is part of the signature, so the order of an erased person signs differently and an older link opens nothing.
- Closed by the entries of their own tables: booking, survey answer, queue number, juror, download of a privacy request.
- No such address: waybill, reconciliation letter, order print. The accountant's link to a pack is the accountant's.

- Architect (2026-12-25): what was paid for stays. A ticket's code still admits at the door, once, and the door shows no name of the person; the code hangs on the line and the ticket's salt, never on the link.
- Before "Erase", on the result and on the Answer tab the card "Still to come for the person" names each coming event with its date and tickets, an open cart quote, an approval waiting, a proof not answered, a running subscription, the customer visits ahead (one row) and an invoice that repeats, each with what happens to it (`pg_privacy_coming()`): tickets still admit, subscriptions end.
- Coming bookings, which are cancelled, have the card beside it. One under way and a request whose deposit waits for a refund are named here (`pg_privacy_coming_bookings()`): they stay, but nobody can tell afterwards who has the thing lent, or whose money it is. Before, the erasure said nothing of them (#22951). Nothing is mailed; the staff decide.
- A proof is named while its page still takes an answer (`pg_privacy_coming_proofs()`, #23212): not on a cancelled order, not once its line was given back whole or its booking is over, the rules that make the order say "Closed" (`commerce/order-line-proofs-booking-over.md`). A line that was sent keeps its proof answerable, so it stays listed. Before, a proof of a cancelled sitting read as waiting.
- New links for tickets and proofs: rows with a copy button on View Order, only on an erased person's order (`pg_privacy_order_new_links()`). A cart quote gets one on its own screen.
- An order of theirs with goods still to send (`pg_privacy_coming_orders()`, #22883) stands first with its units: the erasure takes its name and address, so the staff send or refund it before; until then nothing said that a paid pre-order would never arrive. It warns and refuses nothing. A counter sale with goods to hand over is named the same way.

## What does a new address of this kind need?
- A stored hash: a row in `pg_privacy_public_addresses()` and in its close function. A signature worked out from an order: `pg_privacy_order_erased()` in what is signed. Test: `tests/privacy_public_addresses_test.php`.

Related: docs/memory/core/erased-person-shown.md, docs/memory/core/personal-data-erasure.md, docs/memory/erp/erp-quote-guest-link.md
