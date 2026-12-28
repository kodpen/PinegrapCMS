---
name: erp-credit-limit-and-on-account
description: ERP credit limit (4.98) and "Put it on my account" at checkout (10.60): where the limit is weighed, warn or block, the storefront rule, how the order is stored, queries that must tell it apart.
---

## Where is a credit limit weighed? (`includes/erp/credit.php`, 2026.4.4 step 4.98)
- `erp_accounts.credit_limit` (base currency, 0: none) against what is owed (`erp-credit-owed.md`) plus the invoice being issued. `config.erp_credit_limit_mode` (`erp_credit_mode()`): `warn` or `block`.
- Invoices typed in the ERP: `erp_invoice_issue()` (`invoice_manual.php`) and the API's issue check (`422 credit_limit`). An order's invoice is never held back: the sale happened.
- Counter sales and `POST /orders`, before completion (`pg_local_order_credit()`, #20267), have their own mode: `config_text` `erp_credit_counter_mode` (`erp_credit_counter_mode()`, no row = `warn`). Weighed: what stays owed plus balance and uninvoiced orders on account. `warn` says it first; `block` refuses (422 `credit_limit`), under the credit lock. No figures without the ERP right (`erp:read`).
- In block mode `erp_invoice_issue()` weighs it after `erp_next_number()` with `erp_credit_refusal_locked()` (the account row `FOR UPDATE`): two at once cannot both pass; a refusal rolls the number back.

## What does a sales draft's warning weigh?
- `erp_credit_draft_warning()` (Edit Invoice Draft) weighs `erp_credit_draft_adding()`: the base total the draft stored; for a foreign draft saved without a rate, its total at the draft's own rate or the rate recorded for its issue date (the one `erp_invoice_issue()` takes); no warning when no rate is known.

## How is the limit typed on the account form read?
- The box shows `erp_credit_input_value()` (site separators; a space group is a no-break space). `erp_credit_limit_text_valid()` reads that mark as a space.

## How does "Put it on my account" work? (2026.4.10 step 10.60)
- Setting `config.erp_open_account_payment` (`ERP_OPEN_ACCOUNT_PAYMENT`). Checkout posts `payment_method = 'On Account'`; `submit_order.php` turns it into `'Offline Payment'` (no new enum value) and writes `orders.erp_on_account = 1` and `erp_account_id`. Never for a subscription.
- Who may: `pg_erp_open_account()` (`includes/fn/ecommerce.php`): the signed-in member's active customer account with a credit limit above 0, not in a staff ghost session. Refusal text `pg_erp_open_account_refusal()`, the radio `pg_erp_open_account_option()` (also in the express order).
- Limit rule `erp_storefront_on_account()` (`includes/erp/storefront.php`): what is owed + the account's on-account orders not invoiced yet (`complete`/`exported`; the ledger holds an order only once invoiced) + this order ≤ limit (exactly is allowed). Market orders are weighed in the base currency at their own rate, one without a known rate is refused (#17593). Asked whatever `erp_credit_mode()` says: nobody at checkout reads a warning.
- An order marked Payment Received before its invoice counts only up to a credit balance of the account (#22974): the money entered as a receipt too frees the limit once.
- At submit `pg_erp_open_account_refusal()` reads the figures again under the account's named lock (`erp_storefront_on_account_hold()`, `erp_credit_lock()`, wait 10 s, else "Another order is being put on your account…"); an allowed order keeps it until `pg_order_complete()` has written it.

## How do later steps treat such an order?
- The bank transfer auto-cancel in `job.php` skips it (`erp_on_account = 0`). Its invoice gets the e-archive payment code `DIGER` (`erp_order_payment_method_code()`) and, like every order invoice, the account's payment term as due date. The receipt widget calls it "Put on account"; the classic receipt, its mail and View Order "Put it on my account" (`pg_order_payment_name()`). The automatic invoice counts it as paid (erp-auto-invoice.md).
- `pg_order_awaiting_payment()` and the orders list's "Awaiting Bank Transfer" filter (`payment_method = 'Offline Payment' AND paid_at = 0`) include these orders: check `erp_on_account` wherever the two must be told apart.
