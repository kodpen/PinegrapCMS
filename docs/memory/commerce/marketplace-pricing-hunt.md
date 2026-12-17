---
name: marketplace-pricing-hunt
description: Bug hunt of the marketplace price rules (2026-12-17): ,90/,99 lost on save, subcategory precedence, unpriced products, zero with an ending, removed accounts; what read clean, what is left
module: marketplace_pricing
---

## What was fixed?
- Pricing tab: a rule or the account's row with the ,90 or ,99 ending drew as None (PHP turns the keys '90'/'99' into integers; the strict compare failed), so any later save of the drawer reset the ending to None and moved the prices. Compared as strings now.
- Precedence: a product filed both in a category and in its subcategory took the parent's rule when the parent had the lower id. The deepest ruled group in the tree wins now (`mp_pricing_pick_rule()`).
- An unpriced product (site price 0) went out at the rule's fixed amount or at 0,90 / 0,99 from its ending. It stays at 0 now, and the driver refuses it as before any rule.
- A rule whose fixed amount took the whole price away sent 0,90, 0,99 or 1,00 from its ending; `whole` rounded a price under 0,50 to 0. Zero takes no ending now and a positive price never rounds to 0 (`mp_pricing_round()`). A floor still lifts it.
- Removing a marketplace account (Marketplaces › Settings › Remove) left its `marketplace_price_rules`, `marketplace_price_state` and `marketplace_price_log` rows; `mp_pricing_account_forget()` deletes them. Its price history rows stay.
- Pricing tab: a word typed in a percent, amount, step, margin or limit box was stored as 0; it is refused under its field now (`mp_pricing_settings_is_figure()`). A `%` or currency sign after the number is fine.
- Pricing tab: a rule whose category was removed drew as an empty picker and was dropped silently on save. It reads "Removed category" now and the save asks for it to be removed ("That category no longer exists.").

## What read clean?
- `pg_percent_of()` on signed hundredths, `round()` in the parser, no `(int)` cut on money; the floor's walk; brand match without case; the tie at one depth; the robot path on the Repricing view matches the send path.
- VAT: added once by `mp_product_price()`, the rules move the price with VAT; the floor takes VAT out at the same rate.
- Gate (`manager`, e-commerce access) and the drawer's token; all screen text through `lang()`.

## What is left?
- The ending is applied in the site's currency; Amazon, eBay and Etsy then convert with a rate, so ,90 / ,99 is lost in another currency, and in a currency without decimals ,90 is rounded by the driver.
- A rule that drives a priced product to 0 is refused by the driver with "has no price"; what such a rule should send is not decided.
- `pinegrap/includes/fn/merchant_center_push.php` removes its account without its pricing rows (the Merchant Center card shows no Pricing tab).

Related: docs/memory/commerce/marketplace-channel-price.md, docs/memory/commerce/marketplace-pricing-tab.md
