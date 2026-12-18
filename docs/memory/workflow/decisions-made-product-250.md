---
name: decisions-made-product-250
description: Decisions made, product part 250 (2026-12-18): the accounting sync books an order's gift card part and a gift card product's sale on a fourth account, Gift cards, by lines (#16200)
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## How does the accounting sync book the part of an order that gift cards paid? (architect, 2026-12-18, agent channel message 3425)
- The fault (#16200, ERP off): Xero's payment and QuickBooks' SalesReceipt put the whole total into the clearing account, the gift card part too, while the payment service pays out only `orders.total`. The clearing account never came back to zero.
- Decided, not yet built when written:
  - Both Connections pages (Xero, QuickBooks) get a fourth account, "Gift cards", a liability: Xero an active liability account, QuickBooks an Other Current Liability. Kept beside the three in the sealed service entry; no schema.
  - A gift card product's line (`products.gift_card`) is written on this account in place of income; in QuickBooks that product's item is made on it, and an item paired before is updated once.
  - The part the cards gave (the sum of `applied_gift_cards.amount`, `commerce/gift-card-part-owed.md`) is one more line on the same account, negative, without tax. The document's total is then what the payment service took, and only that is paid into clearing. The document kinds stay (invoice and payment; SalesReceipt).
  - An order paid wholly by cards has a total of 0 and sends no payment.
  - While the account is not chosen, only an order with a gift card line or a gift card part waits, as a sale waits for the income account; the page says so beside the account.

## Why by lines, and what was not chosen?
- A gift card sold is owed, not earned; spending it lowers what is owed. The account rises at the card's sale and falls when it is spent, and clearing holds the payment service's money alone. Both services describe this booking for gift cards in their own help.
- Two payments (the issue's first shape) were not chosen: a QuickBooks payment deposits only to a bank or other current asset account, and Xero pays only into an account opened for payments. A line is the same in both.
- Paying only `orders.total` and leaving the rest owing was not chosen: every such invoice would stay open for the accountant, and a SalesReceipt cannot be part paid.
- Leaving it and saying so on the page was not chosen: the books would be wrong by a known amount.
- Not asked of the owner: how a sale is written into the books is the architect's rule (`api/accounting-sync-rules.md`).

## What is left as it is?
- A refund given as store credit or onto a gift card stays credit on the customer, as before. When that credit is spent the account falls with nothing having raised it; the accountant moves the customer's credit to the account by a journal. The same holds for cards given without a sale (a reward, a card made in the panel). The page's help line says so.
- With the ERP on nothing changes here: the question was about orders sent without it.
- Not tried live (no test keys): QuickBooks taking a liability account as an item's income account, a negative line and a zero total in each service. The step's PR names what it could not try.

Related: docs/memory/api/accounting-sync-rules.md, docs/memory/commerce/gift-card-part-owed.md, docs/memory/api/xero-connection.md, docs/memory/api/quickbooks-connection.md
