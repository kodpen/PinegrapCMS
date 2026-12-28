---
name: decisions-made-schema-136
description: Decisions made, schema part 136 (2026-12-28): a subscription's own line, subscriptions.quantity and subscriptions.line_answers; the e-mail action subscription_updated
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-135.md`.

## May a subscription keep its own product, quantity and form answers? (owner, 2026-12-28, agent channel poll 614, message 11502, #20546)
- Before: a renewal read quantity, price, tax and the product form's answers from the first order's line, so none of them could ever change; the customer had to cancel and order again.
- The poll named "aboneliğe kendi ürün, adet ve yanıt alanları" for the step that lets a subscriber change them from the next charge on. He chose "Önerdiğin gibi başlasın".
- Decided: two columns on `subscriptions`, a table the open version creates. `quantity INT UNSIGNED NULL DEFAULT NULL`: NULL means the first order's line holds. `line_answers MEDIUMTEXT NULL DEFAULT NULL`, JSON: NULL means the first order's answers, `[]` none. The product is `subscriptions.product_id`, there already.
- Shape: the `CREATE TABLE` of the open version takes the columns and one migration step adds them with `install_add_column()` where the table exists already, `baseline.sql` the same, run twice. Nothing is filled in: every row reads as before until its first change.
- Only these two are approved. A typed price, a period of its own or a second line on a subscription is asked of the owner first.

## May a subscription's change send its own e-mail? (owner, 2026-12-28, agent channel poll 616, message 11525)
- Asked with the shop's side of a change. He chose "İkisi de olsun": a mail to the customer after a change, and one move for all subscriptions of a product.
- Decided: the value `subscription_updated` is appended to the ENUM of `email_campaign_profiles.action` and of `email_campaigns.action`, as `subscription_price_changed` was (step 11.0.132). One migration step, the setup SQL the same, run twice; no row of a running site changes.
- The move for all subscriptions of a product needs no schema.

Related: docs/memory/workflow/decisions-made-schema-135.md, docs/memory/plans/subscription-skip-change.md, docs/memory/workflow/decisions-made-product-415.md
