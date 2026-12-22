---
name: erp-auto-invoice-hunt
description: The bug hunt of the automatic invoice from an order and its e-document (PR #15909): two faults fixed, one issue (#15913), what read clean, what was left
---

## Which area was hunted?
- The automatic invoice: `pg_erp_auto_invoice()`, its after-response queue and run (`includes/fn/ecommerce.php`), `erp_auto_invoice_*()` and the writer `erp_invoice_from_order_locked()` (`includes/erp/order_bridge.php`), the bell row (`erp_alert_auto_invoice_refused()`).
- Also the marketplace invoice push (`includes/api/outbound/invoice_push.php`), the order card's invoice and e-document steps, and every trigger: checkout, Payment Received, payment callbacks, gift card shortfall, subscription renewal, `update_order()`, marketplace import and tracking.

## What did PR #15909 fix?
- A marketplace order's invoice stated no e-Archive payment method: the import leaves `orders.payment_method` empty, so Paraşüt sent "Other" and İşbaşı no payment type. `erp_order_payment_method_code()` answers `ODEMEARACISI` for `orders.type = 'marketplace'` (`erp-vuk-509-fields.md`).
- The Site API's order invoice check printed a market order's mismatching totals with the home symbol; the writer and the check now share `erp_order_invoice_total_mismatch()`, in the charged currency.

## What became an issue?
- #15913: a subscription renewal order copies the first order's `charged_rate`, so its automatic invoice carries a months-old rate dated the renewal's day; the fix needs the rule of `commerce/subscriptions-market-currency.md` confirmed.

## What was read clean?
- The decision's order of reasons, paid (paid_at, on account, nothing to pay, gift card shortfall), the minimum in the home currency, the tax number filter and the difference hold.
- One invoice per order: the named lock, the writer's own status and existing-invoice checks, the refusal answered `invoiced` when another request won, the deferred queue keyed by order and trigger and emptied as it runs.
- A cancelled order or invoice: refused by status, a cancelled invoice left to the operator, a marketplace package cancelled in the same pass read cancelled at shutdown.
- `paid_at` is set only by `pg_order_mark_paid()`, checkout and the marketplace import; every one reaches the decision (`pg_order_unmark_paid()` only clears it).
- The marketplace push: only after a done answer, never to a cancelled package, a failure logged and never in `last_error`.

## What was left?
- Lines a marketplace cancels after the import (`mp_order_line_drop()` writes `tax_total = tax × left`): held by the open marketplace line cancel hunt.
- A shipping label or carrier tracking records a parcel without the "when shipped" invoice: decided, it runs only from `update_order()` (`workflow/decisions-made-product-7.md`).

Related: docs/memory/erp/erp-auto-invoice.md, docs/memory/erp/order-to-invoice-hunt.md
