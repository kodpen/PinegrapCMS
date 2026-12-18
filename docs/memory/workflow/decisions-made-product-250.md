---
name: decisions-made-product-250
description: Decisions made, product part 250 (2026-12-18): the accounting sync books a gift card product's sale and the part gift cards paid on a fourth account, Gift cards (#16200)
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## How does the accounting sync book the part of an order that gift cards paid? (architect, 2026-12-18, agent channel messages 3425 and 3427)
- The fault (#16200, ERP off): Xero's payment and QuickBooks' SalesReceipt put the whole total into the clearing account, the gift card part too, while the payment service pays out only `orders.total`. The clearing account never came back to zero.
- Decided, not yet built when written:
  - Both Connections pages get a fourth account, "Gift cards", a liability, kept beside the three in the sealed service entry; no schema.
  - A gift card product's line (`products.gift_card`) is written on this account in place of income.
  - The part the cards gave is the sum of `applied_gift_cards.amount` (`commerce/gift-card-part-owed.md`); clearing gets only what the payment service took.
  - Xero: the invoice keeps its whole total and its tax. Two payments: the payment service's money into clearing (or bank), the cards' part into the Gift cards account. The account must take payments (`EnablePaymentsToAccount`): the page offers only such liability accounts and says how to open one in Xero when none is offered. Each payment keeps its own id, so a retry pays neither twice.
  - QuickBooks: the gift card product's item is made on the account (an item paired before is updated once); the cards' part is one more line of that item, negative, without tax, so the SalesReceipt's total and deposit are what the payment service took.
  - An order paid wholly by cards: Xero one payment into the Gift cards account, QuickBooks a total of 0.
  - While the account is not chosen, only an order with a gift card line or a gift card part waits, as a sale waits for the income account; the page says so beside the account.

## Why, and what was not chosen?
- A gift card sold is owed, not earned; spending it lowers what is owed. Each service is written the way its own guide gives (read 2026-12-18): Xero's developer guide for points of sale treats a gift card as a payment type on a current liability account opened for payments, the same account for the card's sale; Intuit's help has a liability account, an item on it and a negative line of that item at redemption.
- One shape for both was not possible: a QuickBooks deposit goes only to a bank or other current asset account, so a second payment cannot be written there.
- Paying only `orders.total` and leaving the rest owing was not chosen: every such invoice would stay open for the accountant, and a SalesReceipt cannot be part paid.
- Leaving it and saying so on the page was not chosen: the books would be wrong by a known amount.
- Not asked of the owner: how a sale is written into the books is the architect's rule (`api/accounting-sync-rules.md`).

## What is left as it is?
- A refund given as store credit or onto a gift card stays credit on the customer, as before. When that credit is spent the account falls with nothing having raised it; the accountant moves the customer's credit to the account by a journal. The same holds for cards given without a sale (a reward, a card made in the panel). The page's help line says so.
- With the ERP on nothing changes here: the question was about orders sent without it.
- Not tried live (no test keys): Xero's payment into a liability account, QuickBooks taking a liability account as an item's income account through the API, its negative line and zero total. The step's PR names what it could not try.

Related: docs/memory/api/accounting-sync-rules.md, docs/memory/commerce/gift-card-part-owed.md, docs/memory/api/xero-connection.md, docs/memory/api/quickbooks-connection.md
