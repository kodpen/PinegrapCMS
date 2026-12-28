---
name: assistant-chains-census-products
description: Census of assistant chains, put on sale and end of season: price, on sale, stock, group, translation, offer, campaign draft, gift card, cart quote; what the kinds do and lack
---

Read in code on 2026-12-26, not tried: findings, not rules. Paths are under `pinegrap/`. Right on every screen and kind here: commerce, unless said.

## Put on sale: publish?
- Kind `product`: create (`pg_pb_create_product()`, `product_builder.php`) takes `enabled`, `quantity` and `group_ids`, so a new product goes on sale in one change. Update writes its own SQL, then price history, stock, events and marketplaces. Way back: the old value.
- The product screen's save reads the form; `pg_pb_quick_update()` is the callable one.

## Its stock?
- Kind `stock`: there, through `pg_stock_total_write()` (`includes/fn/stock_sales.php`), an absolute number at the default location. Orders that wait take theirs first (`pg_stock_give_waiting()`).
- It writes to people: `pg_stock_notify_heard()` (`includes/fn/stock_notify.php`) tells those who asked to hear of new stock. No way back, so the card says it, and stock comes after the price is right.

## Its group?
- Kind `product_group`, add and remove: there. Changing a group's `enabled` reaches the groups and products under it.

## Its translation?
- No kind writes a product's text: `translation` and `record_translation` hold pages and form records. Kind `translation_update` starts `pg_tr_update()` (`includes/translate/jobs.php`) for the whole catalog, never for one product; manager and above; the engine may charge.

## End of season: the price?
- Tier (`ws_change_tier()`, run 2026-12-26, pinned by `tests/workspace_agent_tiers_test.php`): 3 for a price, a compare-at price, a price changed in bulk by percent and an offer made; 2 for on sale (`enabled`) and an offer's status.
- Kind `product`, one or many (`includes/workspace/bulk.php`, percent). The old price kept as Compare-at Price is a change of its own before it.

## The offer?
- Kind `offer`: create is whole and live at once unless `status` says disabled. Update: status, description and dates alone; code, conditions and results are the offer screen's (`_pg_offer_save()`, `edit_offer_f.php`). Way back: disabled, or an end date. No mail.

## The campaign's draft?
- Kind `campaign`, right `emails`: create (`pg_email_campaign_insert()`, `includes/fn/email_campaign_create.php`), plain text, always paused. Making it ready is another change, which is right for a chain that ends in a draft. A designed body is missing.

## A gift card issued?
- Kind `gift_card`: create and delete, tier 3, always asked. The code is told to nobody. Without a date the card has none, while the screen fills in the store's validity. Missing: update (`pg_gift_card_form_write()`, `includes/forms/gift_card_form.php`).

## The mail that carries it?
- None for a card made by hand, by screen or kind. Only a bought card is mailed: `pg_order_complete_line_gift_cards()` (`includes/fn/order_completion.php`) queues it for its day. No function sends an existing card, so this chain needs one first.

## A cart quote?
- Kind `cart_quote`: create and cancel (`pg_cart_quote_create()`, `pg_cart_quote_cancel()`, `includes/fn/cart_quotes.php`). The link is kept as a hash and the writer drops it; "New link" (`pg_cart_quote_new_link()`) has no kind. Neither mails.

Related: docs/memory/workspace/assistant-chains-census.md, docs/memory/workspace/assistant-chains-census-content.md
