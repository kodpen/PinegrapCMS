---
name: marketplace-settings-ease-round
description: Ease round ER9 of the Marketplaces screen (#15039): what stopped switching a new marketplace's orders on, the Settings drawer now, the one-line help, Connect's switch-on step, what is left
---

## What stopped the job?
- Orders come in only while the account is active (`mp_sync_orders()` reads `mp_accounts('', 'active')`; the webhook receiver checks it too). A new account is created paused on purpose, with "Bring orders in" already on.
- The switch that makes it active was "Send changes to this marketplace" under "Stock and prices", the third group of the drawer, below the credentials. A person who switched on Orders and saved got no orders and no word why.
- The status column's paused alert spoke only of sending; the Imported orders card said "No order has come in yet" while nothing could come.
- Each marketplace's help (Trendyol, eBay, Etsy, Amazon, TikTok Shop, 200 to 270 characters) stood after all its fields; Trendyol's "All three are…" came after Environment and Cargo company.

## How is it laid out now?
- Drawer, tab "Account" (was "Connection"; Pricing unchanged): first an inner-card row "Switch this marketplace on" (`status`), whose line says that while off nothing is sent and no orders come in.
- Then the groups Orders (Bring orders in, with "read every five minutes while the marketplace is on"; Accept new orders automatically), Stock and prices, Shipping; switches are `pg-switch` rows.
- The name and the credentials fold under one Connection row (`pg_settings_fold_row()`, key `mp-connection`, `includes/settings/fold.php` required with `PG_SETTINGS_ENTRY`); a refused name or credential opens it, and the drawer's `invalid` listener opens the fold or the tab a browser-refused box sits in.
- Danger group last: Remove marketplace and the webhook force box.
- Status column: the paused alert says orders do not come in either and carries "Switch it on", which opens the drawer on the Account tab with the switch focused (`data-mp-focus`).
- Imported orders on a paused account: "Orders come in once this marketplace is switched on in Settings."
- Marketplace help: one line above the fields (`mp_settings_provider_hint()`), the provider's full text under a "How does this work?" `<details>` (`mp_settings_provider_help()`), in the Connect dialog and the drawer. The provider `help` keys in `mp_providers()` are unchanged.

## What stays the same?
- Every posted name and value: `tests/marketplace_settings_ease_round_test.php` pins the Connect dialog's and the drawer's names.

## How does Connect offer to switch the account on?
- A new account is still created paused. Connect redirects to `?account=<id>&connected=1`, and the Connect window opens again on its last step.
- Where `pg_marketplace_offers_switch_on()` (`includes/fn/marketplace_status.php`: paused, `pull_orders` on, the connector has `pull_orders`) is true, the step repeats the drawer's line "While it is off, nothing is sent to it and no orders come in from it." with "Switch this marketplace on" (primary) and "Later".
- Switching on starts both the orders and the stock and price sending switched on for the account: a new one sends stock always and prices unless "Send prices as well as stock" was cleared in Connect.
- The primary button ticks the drawer's "Switch this marketplace on" (`edit_status`) and submits the drawer's form: the account screen's own save, no second path. "Later" writes nothing; the paused account shows as before.
- A marketplace without `pull_orders` gets no step: the drawer's "Orders are not brought in from … yet." line and the notice stay. The `connected` flag is dropped from the address once shown.
- Owner and architect (2026-12-11): channel poll 110, message 1731, "Duraklatılmış açılsın, pencere sorsun", in the decisions list by #15125; the architect named the button after the one switch.

## What is left?
- The Matched products card's header actions wrap onto three lines on a phone (`look-marketplace-ranks.md`).
- The Pricing tab and the work cards were not part of this round.
