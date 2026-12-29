---
name: toy-shop-returns-hunt
description: A toy shop's days after the holidays, walked (#22995): stock told when goods are sent again, presents, vouchers, one toy of a set, two years' papers; what read clean, what is left
module: order_send_again, order_send_again_make
---

## What does "Send again" say about the stock?
- Each line of the dialog says "In stock: n"; a set the number its scarcest part allows (`pg_order_send_again_stock_parts()`, `pg_order_send_again_stock()`). A product whose stock is not counted says nothing.
- An empty stock refuses nothing: the count may be wrong and goods may be on the way. After a press the stock did not cover, View Order warns "Stock does not cover this order" and names the products with what was there (`short` of `pg_order_send_again_make()`).
- Before #22995 neither the dialog nor the new order said it, and the customer's mail had promised the goods; only the bell told that a product ran out.
- Cancelling the order sent again puts back only what it took: 0 when the stock was empty.

## What does one toy back out of a set of three give?
- The kept toys' share is taken off the suggestion, the credit note and the VAT, and only the toy that came back goes into stock ([[order-returns-set-kept-amount]]).

## What read clean?
- A voucher that paid part or all of an order: the refund is split between payment money and voucher money; the voucher's part comes back as store credit or a refund recorded by hand, never onto the card ([[order-cancel-gift-cards]]). A guest gets no store credit.
- A coupon that made the delivery free: goods given back one by one add up to what was paid for them; the delivery is never charged afterwards.
- A present: every mail goes to the buyer. The return's screen says who the goods went to and has "The money did not go to the buyer", which leaves the sum out of the mail. The request and approval mails name no price.
- A return after the last day: My Account refuses it, staff can still record it, and the screen says it is late.
- Sold in December, returned the next December: the tax report, the VAT report and Profit and loss count the sale in the first year and the return in the second. A line returned in two parts gives credit notes equal to the refunds.

## What is left?
- The customer's return mails say "Set × 1" came back though two of its toys were kept (#23010; `returns.php`).
- The toys kept of a returned set cannot be returned later: the set's one unit is used up, so a return for them is refused. No decision covers it.
- A longer return period for the holidays is one live setting (`pg_return_period_days_of()`): set back in January, it also shortens the period of those who bought under the longer one. Keeping it with the order needs a decision.

Tests: `tests/order_send_again_test.php`.

Related: [[order-sent-again]], [[order-returns-set-parts]], [[shop-return-period]], [[gift-for-another-hunt]]
