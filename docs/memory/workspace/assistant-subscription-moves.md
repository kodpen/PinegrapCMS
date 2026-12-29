---
name: assistant-subscription-moves
description: The change kind subscription: an assistant proposes a skip, its take back, pause, resume, cancel or other goods; the day or amount it names, its scopes, always asked
---

## What can be proposed?
- Kind `subscription`, action update (`includes/workspace/change_subscription.php`, joined through `ws_ai_store_kinds()`), for Pinegrap AI (`propose_change`) and applications (`workspace.changes.propose`). None is made or deleted.
- `move`: skip, unskip, pause, resume, change or cancel, one a change. It has no column, so it stands in `ws_change_moves()`.
- `date`, for skip and unskip alone: the day of the delivery meant, in the site's time zone. Without it, or with another day, the answer names the right one.
- The id comes from `search_records` (type subscription); its line's `actions` are the moves it takes now and `skipped_date` the day left out.

- `product_id`, `quantity` and `amount`, for change alone: `amount` is text, "81.16 USD". Without it, or with another one, the answer names the right one (`ws_subscription_change_plan()`). Answers of the product's form are carried over; one that is missing sends the person to the Subscriptions screen.

## Why does a skip name its day and a change its amount?
- A card may wait past a charge. The next delivery is then another one, so the press is refused with the new day instead of leaving out a delivery nobody asked about. A price can move in the same way. A card of a change is also out of date once the goods, the answers, the amount or what was told is another than when it was proposed (`from_goods`).

## Who applies it?
- A person with the shop's right (`ecommerce`), every time: classed asks in `ws_talk_leave_kinds()`, `ask_always`, every field tier 3, no undo. The card and its dialog say what the press does, in the Subscriptions screen's own sentences (`ws_subscription_warning()`, called from `ws_change_card_warning()`, so the assistant is told them too as it proposes).
- `customers:read` and `customers:write` for the application (`ws_ai_store_scopes()`).

## What does the press run?
- `pg_subscription_operator_action()`, the Subscriptions screen's own function: the same rules, lock, mail on a cancel, webhooks and history. A change is planned once, and that plan, compared with the amount of the card, runs through `pg_subscription_change_posted()` (`commerce/subscriptions-change-shop.md`).
- The history reads "operator: <username> (#id)". A Workspace viewer carries no username, so the writer reads it.

Tests: `tests/workspace_change_subscription_test.php`.

Related: docs/memory/commerce/subscriptions-skip.md, docs/memory/api/api-customer-subscriptions.md, docs/memory/workspace/pinegrap-ai-store-writes-more.md, docs/memory/workspace/assistant-change-kinds-on-demand.md
