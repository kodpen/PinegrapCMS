---
name: pinegrap-ai-store-writes-more
description: Change kinds commission (status) and cart_quote (made, cancelled) of ai_store_kinds.php, and the store kinds search_records reads (gift_card, commission, cart_quote): scopes, rights, always asked
---

## What do they add?
- Two kinds of `ws_change_types()` from `ws_ai_store_kinds()` (`includes/workspace/ai_store_kinds.php`), only where the shop runs and the tables exist.
- `commission` (update): `status` pending, payable, ineligible or paid, written by `pg_commission_status_save()`, the save Edit Commission and `PATCH /commissions/{id}` share. A referral's reward is refused (`ws_ai_store_commission_refusal()`).
- `cart_quote` (create, update): a new one takes `lines` (each "product_id x quantity", "12:3" or "12" for one), `contact_id`, `valid_until`, checked by `pg_cart_quote_create_check()` and made by `pg_cart_quote_create()`, as Add Cart Quote and `POST /cart-quotes`.
- A new quote's card names each product (`ws_ai_store_cart_quote_text()`); the contact stays a number, since a channel's members without the contacts right read the decision.
- A quote's only update is `status` cancelled on an open one (`pg_cart_quote_cancel()`).
- A new quote's link is kept only as its hash, so the person who applied it gives it out with New link on the Cart Quotes screen; the guide tells the model so.

## What if a product is named twice?
- Its quantities are added up, as `POST /cart-quotes` does (`pg_cart_quote_lines_clean()`), and the card shows the sum: "79 x 2" twice reads × 4. `lines` is marked `'each'`; without it the second equal entry was dropped (#23902).
- In one text a comma before a digit ends no entry: "79 x 2, 80 x 1" and new lines are two products, "79 x 2,80 x 1" is refused with "Each product needs a whole quantity…".
- The entries are kept as they were read when the change was proposed, so one that waits is applied as its card shows it.

## How does Pinegrap AI find the ids?
- `ws_ai_store_read_kinds()` joins `search_records` and `read_record` through `record_ai_site.php`: gift_card, commission, cart_quote, each marked read (`ws_ai_seen_record()`), so `propose_change` takes the id.
- A gift card is read under gift_cards:write (assistant keys hold no gift_cards:read); its code shows only its last four characters, a store credit is marked. A cart quote shows its state and lines, never its link's hash.
- So Pinegrap AI deletes a gift card (PP4a's kind) once it found it there.

## Which permissions and rights?
- `ws_ai_store_scopes()`: commission commissions:read and :write, cart_quote orders:read and :write; `ws_ai_store_scope_refusal()` names the missing one. An application's proposal asks the kind's read scope (`ws_proposal_scopes()`).
- The person who reads or applies needs the store's right (`ecommerce`), as on Commissions and Cart Quotes.

## Are they ever applied without asking?
- No. Both are classed asks in `ws_talk_leave_kinds()`: a commission's move is announced to the webhooks and paid records a payment; a cart quote is announced and has no undo (no delete). The commission's status and the quote's cancel are tier 3; both kinds are `ask_always`, so no channel agent has one applied at once.

Related: pinegrap-ai-store-writes.md, assistant-job-leave.md, agent-risk-tiers.md, workspace-ai-read-site-records.md
