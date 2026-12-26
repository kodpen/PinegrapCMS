---
name: decisions-made-product-362
description: Decisions made, product part 362 (2026-12-25, architect): documents accepted only when shown, free products alone, offline payment per checkout page, a refund without the goods, a pre-order's contract
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-361.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## When does an order say that the legal documents were accepted? (architect, 2026-12-25)
- Only where its buyer was shown them. Before: an order made by a form's fee or a booking's deposit left `legal_acceptance` empty, `pg_order_legal_acceptance_read()` read empty as "both accepted", and copies were kept and mailed as accepted.
- Every order of a fee or a deposit notes "no document shown", as a submission typed in by staff does; orders already made stay.
- A test walks every door that makes an order (checkout, form fee, booking deposit, staff's typed order, API, a renewal) and fails for one that leaves the field empty.

## May products with a price of 0 be ordered on their own? (architect, 2026-12-25, issue #20551)
- A switch in the E-Commerce settings, "Free products can be ordered on their own", one `config_text` row, off at first, so no running shop sends samples alone after the update.
- It counts only for a product whose own price is 0. A line an offer made free stays refused, switch on or off.
- The delivery method's price applies; where that is 0 too, the order completes as an order with nothing to pay. One function answers for the cart, the checkout, staff's order and the API.

## Who is offered offline payment on a checkout page? (architect, 2026-12-25, issue #20577)
- Before: the designed checkout wrote `express_order_pages.offline_payment_always_allowed = 1` at every render, so every visitor was offered it while "Only on specific orders" was on.
- The page's own flag is the truth: written once when the page is first provisioned (1 where the site's box is off, else 0), then read; the designer's switch is honoured.
- Offered when offline payments are on and one of: the site's box is off, the page says always, staff allowed it for the order. One function for the classic and the designed checkout.
- No data step: a running shop's row holds 1 and keeps what it did. A new shop starts with the box off. The Payment methods box names, with a link, the pages that allow it for everybody.

## May a return be refunded without the goods? (architect, 2026-12-25, issue #20553)
- Yes: "Refund without the goods" on an approved return, for every reason, as staff's call. Before, goods that arrived dead or broken had to be marked as received back.
- Its own sentence in the approval mail and on the customer's page (nothing to send back), its own history line, no stock movement, the amount as for a received return; the same move through the API and MCP.
- If telling it apart needs a column or a new status value, it goes to the owner first.

## What does the contract say of a pre-order's delivery? (architect, 2026-12-25, issue #20554)
- Before: the product's line named its day while the paragraph went on saying thirty days from the order.
- A field `^^preorder_delivery^^`: empty for an order without a pre-order line, else one sentence naming the day of each such line. The shipped paragraph says thirty days at the latest, except for a product sold as a pre-order, which is delivered from the day named for it.
- Every shipped language. A shop's own copy of the text is never touched; the Legal documents screen says once that the shipped text has a new field.

## Which lines does staff's "Add return" offer? (architect, 2026-12-25, #20508)
- Every returnable line of a paid order, with or without a delivery. A line with no delivery (a ticket) is received at once; the refund voids the named tickets, unchecked ones first. The API and MCP door the same; the buyer's own form stays.
