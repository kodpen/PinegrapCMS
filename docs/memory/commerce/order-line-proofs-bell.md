---
name: order-line-proofs-bell
description: The bell rows of an order line's proof (action order_proof): a proof to be sent, the buyer approved, the buyer asked for changes; for whom, how often, what is not in them
module: order_proofs
---

## When does the bell ring for a proof?
- "Proof to send #…", once an order as it completes with a marked line (`pg_order_proof_notify_staff()`), marketplace imports too.
- Architect (2026-12-28, #22453): each answer of the buyer too, an approval as well: "Proof approved #…", "Proof to change #…". `pg_order_proof_buyer_answer()` calls `pg_order_proof_notify_answer()`, so the page and the storefront API both ring it; it does not depend on the mail or on a Commerce e-mail address.
- Not for the same answer sent again, for a refused one, or for an approval that staff wrote down.

## Who gets it, and what does it say?
- One action, `order_proof`, for all three: the same people, the store group, no device banner. `order_total` holds the answer (`approved`, `changes`, empty for a proof to send), as for `order_return`; `pg_notification_display()` words it in the reader's language.
- The buyer's own text is not in it: it would outlive an erasure. The row opens the order, where it stands.

Tests: `tests/order_proofs_buyer_test.php`.

Related: docs/memory/ui/bell-titles.md, docs/memory/commerce/order-line-proofs-buyer.md
