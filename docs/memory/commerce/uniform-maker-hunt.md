---
name: uniform-maker-hunt
description: "Bug hunt of a maker of work and school uniforms (2027-01-01, #24110): one order of many sizes with a name on each, its proofs, sizes exchanged, a group's prices, a short pack; fixed, clean, left"
module: return_exchange_press, order_line_apart, return_exchange, pack, order_proofs_buyer
---

## What was walked?
- A maker of uniforms whose wearer, buyer and payer are three, on a sandbox: a shirt in five sizes with a name on each and a proof, a school set of three parts, four employees of one firm in a contact group with 20 % off, an allowance as store credit. Orders of 5 to 14 lines; panel, My Account, `proof.php`, `withdraw.php`, Pack, pick wave, slip, API.

## What was fixed? (#24110)
- A second wrong size of one line, its piece not named by staff, was exchanged for a shirt with the first name again: [[order-returns-pieces]].
- Twelve shirts of one order had twelve proofs, mails and cards that all read "Work shirt", the shop's "Changes asked for" mail too. So did the boxes of the withdrawal page, its receipt and "Still to come" of the shipping mail: [[order-line-sizes-apart]].
- "Missing from this parcel: Work shirt × 1" on the slip of a box closed short, on the order screen and the pick list did not say the size: [[pick-pack-slip]].
- An exchange was priced without the offer of the customer's contact group: [[order-return-exchange-wish]].
- Goods that left without their proof still told the buyer "A proof is to be sent"; they read "Closed": [[order-line-proofs-model]].

## What read clean?
- Exchange: twelve lines at once with an order discount (to the cent), cheaper, dearer, sold out, an exchange of an exchange, one return for each of two addresses, an order paid whole by store credit whose last day had passed.
- Proofs: a line that waits keeps its whole address out of waves and Pack; staff approve with a reason; an exchange order asks for a proof of its own.
- Pack shows every name under its product, the slip every line's; the return forms of buyer and staff name each piece.
- Sent, returned and proof states of one order agree in the panel, in My Account and in the API.

## What was left?
- Nobody records which of several alike pieces left first: a pack closed short counts the first lines as sent. Staff type the shipped quantity of the right line on View Order.
- Each line's proof has a mail of its own, with one subject for the order; twelve lines are twelve mails.
- One invoice for many orders of a firm: #20545.
- Not walked: refunds to credit and gift cards (#24064, #24095), merged accounts, 40 credits in a day, a pre-order of sets, pickup by class, the firm's payment on account and the assistant (`workwear-firms-hunt.md`, `product-preorder-hunt.md`, `stock-pickup-hunt.md` hold most of them).

Tests: `tests/return_exchange_card_test.php`, `tests/order_line_apart_test.php`, `tests/order_proofs_buyer_test.php`, `tests/pack_slip_test.php`, `tests/return_exchange_test.php`.

Related: docs/memory/commerce/workwear-firms-hunt.md, docs/memory/commerce/club-kit-order-hunt.md
