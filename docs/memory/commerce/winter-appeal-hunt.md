---
name: winter-appeal-hunt
description: Bug hunt of a charity's winter appeal (2026-12-23, #19133): a payer reminded of a paid order, a suggested gift taken for a price error, a review or reorder asked of a giver; what agreed, what is left
module: sales_watch, reviews, customer_rhythm_pass
---

## What was walked?
- On a sandbox, on the classic donation pages: gifts of 5 to 50,000, "1.500,50" and "1,500.50", a double press, a gift in euro, a gift in somebody's memory, a company's gift, a monthly gift and one that starts later, bank transfers marked paid, a renewal (the charge itself stood in), a cancelled gift, invoices, the appeal closed with a gift still in a cart.

## What was fixed?
- The overdue reminder went to customers whose order was paid (`erp/erp-overdue-second-notice.md`).
- Sales watch took a lowered suggested amount for a price error and could take the donation off sale (`sales-watch-price.md`).
- The review request asked givers to review their donation (`product-review-request-email.md`).
- A regular giver's reorder reminder named the donation, and its link offered nothing (`customer-rhythm-reorder-link.md`).
- A delivery note was offered and written for a gift of money (`erp/erp-waybill-per-address.md`).

## What read clean?
- Every typed form of an amount gave the same sum on the receipt, the order and the Order Report; one double press, one order; 100.00 EUR at 0.8 is 125.00 USD, printed in both.
- The words of a gift in somebody's memory reach the receipt and the order screen.
- A closed appeal: a product switched off leaves the cart with a sentence, its page answers 410; the donation page itself stands.
- The Order Report by Billing Email adds up one person's gifts whatever the capitals, which is how a year's total per giver is read. A guest who gives again is a new contact each time, so a contact's own order list may hold only a part.

## What does Pinegrap not do for an appeal?
- The goal bar of the Charity template is typed by staff, not counted from orders (`designer/design-template-charity.md`).
- A monthly gift by bank transfer is one order: no subscription is made and nothing comes due again.
- No report splits monthly from one-time gifts, and no e-mail field holds a contact's total of a year.

## What was left?
- Issues: #19218 My Invoices of a paid order, #19219 the subscription's product code shown as its name, #19220 a price of 0.00 in structured data, #19221 donations "without a cost" in Profit and loss.
- Not walked: a real card payment, the Charity template's own pages, a mixed cart of gift and goods, the volunteer form (hunted before).

Related: docs/memory/commerce/supporter-gives-hunt.md, docs/memory/commerce/order-discount-donation.md
