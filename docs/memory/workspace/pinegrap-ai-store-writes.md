---
name: pinegrap-ai-store-writes
description: Change kinds return (moved, refunded) and gift_card (issued, deleted) of ai_store_kinds.php (PP4a): the app's write permission, Claude's route, always asked
---

## What do they add?
- Two kinds of `ws_change_types()`, added by `ws_ai_store_kinds()` in `includes/workspace/ai_store_kinds.php` (loaded at the end of `ai.php`), only where the shop runs and the tables exist.
- `return` (update): `status` approved, rejected, shipped, received, closed or refunded, with the fields each move reads (`ws_ai_store_return_refusal()`), as the return's screen moves it. Written by `pg_return_staff_move()` (status_was: the status read) or `pg_return_refund()` (method driver or manual, amount in minor units).
- `gift_card` (create, delete): amount, expiration_date, notes; a new code from `generate_gift_card_code()`. Delete only one not spent from and no store credit, as `DELETE /gift-cards/{id}` refuses.
- Each kind's model text is its `guide` key, which `ws_ai_changes_guide()` appends to its line.

## Who may propose one?
- Pinegrap AI through `propose_change`, only while its application holds the kind's permissions (`ws_ai_store_scopes()`): orders:read and orders:write for a return, gift_cards:write for a gift card. Else `ws_ai_store_scope_refusal()` answers the tool with the permission, the Pinegrap AI row of Site Settings > Assistants and agents, and the insufficient_scope hint Claude gets.
- Claude and an application: `workspace.changes.propose` takes both kinds; `ws_proposal_scopes()` asks the kind's `scope` key (orders:read; gift_cards:write, since no assistant key holds gift_cards:read). Their direct routes stay `returns.update` and `gift_cards.*`.
- The person who applies needs the ecommerce right, as on Orders and Gift Cards.

## Are they ever applied without asking?
- No. Owner (2026-12-14, `workflow/decisions-made-product-234.md`): a refund asks every time. Both are classed asks in `ws_talk_leave_kinds()`, every field is tier 3 (no undo on the card), and `ask_always` keeps `ws_agent_applies_at_once()` from applying one for a channel agent of any tier.
- A gift card is never named by its code on a card or to the model: `names` is empty.

## What is left?
- A commission's status, a cart quote made or cancelled, and gift cards, commissions and cart quotes read by search_records (so a gift card is deleted by Pinegrap AI too): `pinegrap-ai-store-writes-more.md` (PP4d).
- Product attributes and an offer made new: `workspace-ai-store-attribute-offer.md` (PP4g). Store settings: `workspace-ai-store-setting-writes.md`. The content's calendars, bookings, comments and submissions: `pinegrap-ai-agenda-writes.md` (PP4c). The content's menu items, short links and folders: `pinegrap-ai-content-writes.md` (PP4b).

Related: pinegrap-ai-store-writes-more.md, docs/memory/plans/pinegrap-ai-claude-parity.md, assistant-job-leave.md, agent-risk-tiers.md, workspace-record-changes.md
