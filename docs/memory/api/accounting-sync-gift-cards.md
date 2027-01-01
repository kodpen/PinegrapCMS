---
name: accounting-sync-gift-cards
description: Accounting sync, ERP off: the Gift cards account (fourth role), a gift card product's line, Xero's two payments, QuickBooks' negative line, what waits, what was not tried live (#16200)
module: accounting_sync_xero, accounting_sync_quickbooks
---

## Why is there a fourth account?
- Bug #16200: with the ERP off, Xero's payment and QuickBooks' SalesReceipt put the whole sale into the clearing account, the gift card part too, while the payment service pays out only `orders.total`; the clearing account never came back to zero. The rule is the architect's (2026-12-18, agent channel messages 3425 and 3427), beside `accounting-sync-rules.md`.

## Where is it chosen?
- Both Connections pages, Connection details › Ledger accounts, "Gift cards account" (role `gift_card`, posted `xero_account_gift_card` / `quickbooks_account_gift_card`), kept with the other three in the sealed service entry. No schema change.
- Xero offers an active account of class LIABILITY with `EnablePaymentsToAccount`; with none, the field says how to tick "Enable payments to this account" in Xero. QuickBooks offers Other Current Liability.

## How is a sale paid, in figures?
- `pg_accounting_sync_gift_card_split($grand_total, orders.total, cards)`: cards = SUM(`applied_gift_cards.amount`) (`commerce/gift-card-part-owed.md`), at most the sale; service = `orders.total`, at most what the cards leave. A card that fell short leaves the rest owing.
- `pg_accounting_sync_xero_order()` reads both and the ids of the order's gift card products (`products.gift_card`) as `gift_card_products` and `paid`.

## What does Xero get?
- The invoice keeps its whole total and tax; a gift card product's line has AccountID the Gift cards account (`pg_accounting_sync_line_account()`).
- The payment row makes up to two payments (`pg_accounting_sync_xero_payment_plan()`): the cards' part into Gift cards (Idempotency operation `gift-card`, its PaymentID kept at once as the row's `sync_token`), then the service's part into clearing or bank (`create`, `remote_id`). A retry with `sync_token` set pays the service part only. Paid wholly by card: one payment, its id both.

## What does QuickBooks get?
- A gift card product's item is made on the Gift cards account; one paired or found before is moved there once by a sparse Item update, kept as an `item` pairing with local_table `item_account_products` naming the account.
- The cards' part is a negative line "Paid by gift card" with item `pg-gift-cards` (pairing local_table `gift_cards`, id 0), untaxed (US NON, elsewhere the code matched to 0%), left out of TxnTaxDetail. The SalesReceipt's total and deposit are the service's money; paid wholly by card, 0.

## What waits while the account is not chosen?
- Only an order that sells a gift card product or that cards paid part of (`pg_accounting_sync_gift_card_account_needed()`), as a sale waits for the income account: Xero's sale waits for a card product, its payment for a card part; QuickBooks' SalesReceipt for either. Other orders are sent as before.
- A non-US QuickBooks company with a card part also needs the site's 0% rate matched.

## What stays as it was?
- With the ERP on nothing changed. Refunds as before: store credit or a refund onto a card stays credit on the customer (the field's help says so).
- A refund that names no lines, of an order that sold a gift card product, is shared over rate and account (`pg_accounting_sync_refund_parts()`): the card product's part goes off the Gift cards account (Xero AccountID, QuickBooks its item); waits while not chosen. Before the hunt of 2026-12-19 it all came off income.

## What was not tried live?
- No Xero or Intuit test keys: Xero's payment into a liability account, QuickBooks taking a liability account as an item's IncomeAccountRef, its negative line, a zero-total SalesReceipt and the item move. Tests: `tests/accounting_sync_gift_cards_test.php`.

Related: docs/memory/api/xero-sync-driver.md, docs/memory/api/quickbooks-sync-driver.md, docs/memory/api/xero-connection.md, docs/memory/api/quickbooks-connection.md
