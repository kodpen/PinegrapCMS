---
name: subscription-address
description: Plan (owner 2026-12-23): a subscription keeps a delivery address the customer and the shop choose from the address book, renewals go to it, receipts to the current e-mail; steps SA1-SA3
priority: 7
---

## Why?
- A customer with a monthly delivery moved and changed their address; the renewals still went to the first order's address and the receipt to the old e-mail, and no screen showed where a subscription ships (#18856, tried on a sandbox).
- `pg_subscription_renewal_order_write()` copies the first order's customer, billing and recipient every time (`commerce/subscriptions-renewal.md`).

## What is decided?
- Owner (2026-12-23), `workflow/decisions-made-product-316.md`: the subscription keeps a delivery address chosen from the customer's address book; with no choice the first order's address, as before; the receipt goes to the account's current e-mail.
- The column `subscriptions.address_book_id`, nullable: `workflow/decisions-made-schema-88.md`. No other schema change; a step that seems to need one stops and asks.
- A deleted entry, or one that is not the customer's own, falls back to the first order's address and the screens say so. The billing address stays the first order's.
- An address that changes the tax changes the amount by the 14 days' notice only (`commerce/subscriptions-price-notice.md`, `commerce/subscriptions-renewal-tax-rate.md`).

## Which steps are there? (claim as `[plan:subscription-address] SA1 — …`)
The plan's holder marks lines `free`; a line without the word waits. Red tests first. SA1 and SA2 say "Part of #18856" in their body; the step that lands last says `Fixes #18856`.

- SA1 (M) `free` The column and the renewal.
  - The schema step of part 88, in `baseline.sql` too, rerun twice on a dev database; the PR body names the `[SCHEME]` item.
  - `pg_subscription_renewal_order_write()` takes the recipient from the chosen entry while `address_book.user` is the subscription's `user_id`, else the first order's; the receipt's address is the account's current e-mail on every renewal.
  - One function sets the address: it checks the entry is the customer's own and the subscription is neither cancelled nor ended, and writes an event to `subscription_events`. A tax that differs writes the price notice.
  - Tests beside `tests/subscriptions_renewal_test.php`: chosen, not chosen, deleted, another customer's entry, the e-mail, the notice.
- SA2 (M) after SA1: My Account. The "Subscriptions" section shows each subscription's delivery address and "Change address" opens the customer's address-book entries to choose from (`commerce/subscriptions-account.md`).
  - A subscription that fell back says so in one sentence. The page is opened on a sandbox as a customer and the PR's "Screen check" is filled.
- SA3 (M) after SA1: the shop and the assistants. The panel's Subscriptions screen shows each subscription's address and lets staff choose among the customer's entries (`includes/fn/subscriptions_operator.php`).
  - `GET /customers/{id}/subscriptions` returns the address; a move sets it with `dry_run` (`api/api-customer-subscriptions.md`); the schema and the MCP tool in the same PR. Pinegrap AI has no subscription move today: the step adds its row to the register `ws_ai_parity()` (`workflow/decisions-made-product-272.md`).
  - The screen is opened on a sandbox and "Screen check" is filled. The step that lands last corrects `commerce/subscriptions-renewal.md`; the architect then deletes this plan.

## What is not in the plan?
- A billing address of its own, an address typed in without the address book, one address for several subscriptions at once, a change of the delivery day.
