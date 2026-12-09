---
name: bug-hunt-areas-marketplace-status
description: Bug hunt of the marketplace figures of the Marketplaces screen and the dashboard card (2026-12-09): no fault found, what read clean, what is left
module: marketplace_status
---

## Which area was it?
- `includes/fn/marketplace_status.php`: the reads the Marketplaces screen (`marketplace_settings.php`) and the dashboard's Marketplaces card (`includes/dashboard/v2/cards/markets.php`, `ui/dashboard-v2-markets-card.md`) share. Hunt of 2026-12-09.

## What was fixed?
- Nothing: no fault a user meets was found.

## What was read and found clean?
- Queue counts: the query per account or for every account, every status present with 0, a failed query counting nothing; account delete and "Stop using this account" (Merchant Center) delete the account's queue rows, so the card's totals hold no rows of a removed account.
- Last run: `config.marketplace_sync_last_run` is written with `UNIX_TIMESTAMP()`; 0 shows "Never" on the screen and no foot note on the card.
- Today's bounds: `init.php` sets PHP and MySQL to the site's time zone (Site Settings), so the card's `strtotime(date('Y-m-d'))` is the site's midnight. An imported order is dated by its creation time (`mp_order_date()`, `commerce/marketplace-order-date.md`) and inserted `complete`; a package split is counted once; a failed import (`order_id = 0`) and a deleted order join nothing; map rows of a removed account are never listed.
- Account state: only the connector writes `last_error` (cleared on success); no code writes status `error`, so the screen's Active/Paused pill and the card's Error tag (from `last_error`) agree as `ui/dashboard-v2-markets-card.md` describes.
- Access: the card's gate (role below 3, commerce on, tables there, one account) is the screen's `validate_area_access('manager')` and `validate_ecommerce_access()`.
- Escaping: the screen prints the name and the error with `h()`; the card's renderer builds text nodes (`pg_dash_cards_shop.js`), the error as the link's `title` property.
- Texts: every key resolves in the Turkish shards (`check_lang.php`); the plural forms print as "1 hour ago", "2 days ago".

## What is left?
- A Google Merchant Center account (`pull_orders` off) shows "0 orders today" on the card, which is true but says nothing; a look question, not changed.
- The card's "Waiting to send" counts the waiting rows of paused accounts too, which wait until the account is resumed; true, not changed.
