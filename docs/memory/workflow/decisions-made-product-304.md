---
name: decisions-made-product-304
description: Decisions made, product part 304 (2026-12-23, architect): the checkout form at sign-in, who an offer counts as the same customer, a membership order's receipt, an erased address
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-303.md`.
- These four are written as rules only (`workflow/access-findings-off-github.md`).

## What does the one-page checkout keep of a typed form when the visitor signs in? (architect, 2026-12-23)
- When the billing e-mail typed in the form is not the account's, the personal fields the form kept in the session are cleared at sign-in and the account's own saved address is used. One pure function decides.
- The incomplete order's own row is cleared with it, or the page fills the fields again from the row: the billing details and the custom billing answers as an opened cart link clears them (`pg_cart_link_reset_billing()`, `commerce/cart-link-order-owner.md`), and the recipients' addresses with their custom shipping answers. Taxes and totals are worked out again in the same request.
- Kept: the cart's lines, the recipients and their names, arrival dates, a coupon, applied gift cards and store credit.
- Nothing is cleared when the cart was already that account's before the sign-in: a member may type a billing e-mail other than the account's on purpose.
- The typed e-mail is the session's, else the row's; with neither, the session goes on whole.

## Whose orders does an offer count for "new customer" and for its limit per customer? (architect, 2026-12-23)
- For a member: the account's orders and the guest orders placed with the account's e-mail.
- For a guest: every placed order whose billing e-mail is the cart's, whatever account it carries (architect, 2026-12-25, `decisions-made-product-343.md`).
- Addresses are compared as `pg_referral_fold_email()` folds them. One pure function serves both the condition and the limit (`pg_offer_customer_conditions_met()`, `pg_offer_usage_counts()`). The cart never says why an offer does not apply.
- A stored folded address would be a schema question.

## What does the receipt of an order that sold a membership tell the buyer? (architect, 2026-12-23)
- The receipt page, its plain text and the order e-mail name the member number and where the membership is opened. Only on a complete order, on no other page, from one pure function.
- How the membership then reaches an account the buyer already has: `decisions-made-product-301.md`.

## Does a personal data erasure keep a digest of the erased address? (architect, 2026-12-23)
- No. An erasure keeps no digest of the erased address either, so an old link signed over that address alone cannot be told from one of a new holder; that edge stays (`core/personal-data-erasure.md`, `erp/erp-audit-erased-own-address.md`).
- A preferences link sent to a known contact is to carry the contact, so that fewer links are signed over the address alone (`core/unsubscribe-old-link.md`).

Related: docs/memory/commerce/order-access-account.md, docs/memory/core/email-address-moved.md
