---
name: credit-name-in-totals
description: The totals line of an order paid with store credit, a gift card or both - its name on the checkout, the order page, the mails, the papers and the panel (#20976, #20996)
module: credit_in_totals, store_credit
---

## What is the totals line of store credit called?
- Symptom (#20976): the box and the applied list said "Store credit", the totals line below "Gift Card".
- Credit alone: "Store credit". A gift card alone: "Gift Card" (or "Gift Cards"). Both: two lines, credit first. The same on the checkout, order preview, order page, receipt mail (HTML and plain text), View Order, the printed order and the printed invoice; the heading over the applied cards is "Store credit" when every card is credit.
- `orders.gift_card_discount` stays the one stored figure. `pg_credit_order_totals_lines()` (`includes/fn/credit_in_totals.php`) divides it: the cards pay in the order they were applied, each what it can; what no card accounts for is a gift card's.
- A new place that prints the discount calls that function, never `lang('Gift Card')`.

## How does a designed page get two lines?
- `pg_credit_name_line()` renames the layout's gift card line, or copies it for the credit, while the page is drawn; the saved tree is not written. Flags of the two lines: `has_store_credit_line`, `has_gift_card_line`; `has_gift_card` still means any card.
- A design that places `__cart_store_credit` / `__order_store_credit` itself keeps its own words; the gift card token is then the plain cards' alone. A figure with no label beside it keeps the whole amount.
- The checkout script redraws both (`creditPart()` in `widgets_express_order.php`).

## Is a card that gives nothing listed?
- No (#23342): where the cards before it cover the total, the later one stays applied and is not spent, and the checkout does not name it. Symptom: "-$0.00" with a Remove link on Order Preview.
- `pg_credit_rows_taken()` for the data of Order Preview and Express Order (layout, template, widget), `pg_sw_list_checkout_rows()` for the designed Express Order's list; the built-in pages skip it in their loop. The names count the paying cards alone: `pg_credit_applied_heading($cards, $paid)`.
- A placed order needs none of this: `pg_order_complete_gift_cards()` deletes the rows that were not needed, so the receipt, the mails and View Order never see them.

## What of a page's own layout file?
- The shipped files print `$store_credit_info` and `$plain_gift_card_info`. A file changed by the site before this keeps `$gift_card_discount_info`, the sum under "Gift Card", so its total still adds up.

Related: docs/memory/commerce/store-credit-checkout.md
