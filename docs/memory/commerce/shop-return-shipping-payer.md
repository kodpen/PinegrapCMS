---
name: shop-return-shipping-payer
description: Who pays for sending returned goods back: one function (country, day asked, reason), the shop's fault, countries whose law decides, where the buyer reads it, OrderReturn.return_shipping_paid_by
module: return_period
---

## Who pays the way back?
- `pg_return_shipping_of($return, $window)` (`includes/fn/return_period.php`) is the one answer for a stored return: `shop`, `customer` or '' (nothing is told). Never compare reasons, days or settings at a caller.
- Two selects of Site Settings, E-Commerce, "Return shipping within the legal period" and "Return shipping after the legal period", both "The shop pays" at first. The day the buyer asked decides which one holds; the last legal day is inside.
- A reason that is the shop's fault (damaged, faulty, wrong item, not as described): always the shop, in every country, no setting. The mark is on the list, `pg_return_reason_list()`; `pg_return_reason_is_fault()` reads it.
- A return code is one the shop pays the carrier for: the shop. A counter sale is not sent: ''.
- Until the settings are saved nothing is told anywhere, a country's law and a return code included; System Status names it in the row of the return period.

## Where does the law decide?
- In Türkiye and Brazil the shop pays within the legal period: the second value `shop` of the entry in `pg_return_legal_countries()`. The select is then shown fixed, with a line that says so.
- Türkiye's third value `carrier`: free when the buyer uses the carrier the approval names, so the sentence names it.
- EU, EEA, United Kingdom: a buyer not told before ordering owes nothing (Directive 2011/83/EU, art. 6(6)), so the sentence must also stand in the shop's own terms.

## Where does the buyer read it?
- Before a return: the receipt e-mail (`pg_order_receipt_return_shipping()`, an order that sends goods, gift cards aside; never on the order's page) and the return form (`pg_return_shipping_form_text()`, for a request made today, token `__return_delivery_shipping`).
- `pg_return_shipping_terms()` is the sentence for the whole period and no one return: use it for the shop's terms and for a page a withdrawal is made on.
- After asking: the request on the order page, "How to send it back" (`pg_return_how()`: after the address, before the words a code follows) and the approval mail.
- Staff: "Return shipping" in the Delivery card of the return. API and MCP: `return_shipping_paid_by` (read-only, null when nothing is told).
- The markup says free only when the shop pays in both parts (`pg_return_fees_told()`).

## What does the setting not do?
- It takes nothing off a refund and adds no charge. A fixed return fee is not offered; it waits for a shop that asks.

## Decision
- Architect (2026-12-25): one function for every door, the law's countries fixed, the shop's fault always the shop's cost, the sentence before and after the order, nothing told before the save.

## Tests?
- `tests/return_period_test.php`, `tests/api_order_returns_test.php`.
