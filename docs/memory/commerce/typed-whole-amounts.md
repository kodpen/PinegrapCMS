---
name: typed-whole-amounts
description: Panel forms refuse a typed fraction in a currency without decimals (JPY, KRW, CLP, VND), naming it; an old stored one still saves; import, bulk price changes and variant rules round
module: order_currency, gift_card_list_edit, zone_list_edit, shipping_method_list_edit, market_prices, store_credit_staff, referral, erp_openings, order_payments_bulk, minimum_order
---

## What happens to 19.99 typed in a yen shop's panel?
- The form is not saved: "Unit Price: Japanese Yen (JPY) has no decimals. Enter a whole amount." It was stored as 1999 hundredths before and charged as ¥20.
- `pg_money_fraction_refusal($label, $minor, $code, $stored)` (`includes/fn/order_currency.php`) answers the sentence, or '' when all is well. The server decides by the currency's code (`pg_currency_decimals()`), never by the symbol: "¥" is the yuan too, which has decimals.

## A record that has a fraction from before?
- It saves as long as that box is not changed: the caller passes the stored amount as `$stored`. A new amount must be whole.

## Which currency is asked?
- The shop's own (`pg_shop_currency_code()`) for products, shipping methods, zones, containers, offers, gift cards, store credit and referral rewards.
- The market's for "Prices by market", the order's for refunds (View Order, View Return), the document's, account's or till's in the ERP.

## What does the box look like?
- `pg_money_box()` fills it without decimals when the amount is whole; `pg_money_box_mask()` still lets them be typed, so "12.50" is refused by name and not read as 1250.

## The product import?
- It rounds the price, the compare-at price, the extra shipping cost and the prices by market, stores them and says in how many rows and which (`pg_products_import_row_prices()`, `pg_market_prices_whole()`). A file of thousands of rows is not turned back for a fraction.

## A price the panel works out?
- It comes out whole, rounded once on the exact figure (`$step`, `pg_shop_money_step()`): 1,999 raised by 10% is 2,199, not 2,198.90. Edit Products and the Catalog Manager (`pg_bulk_price_change()`, `pg_explorer_bulk_product_new_price()`, `pg_percent_off()`), the Workspace's bulk change (`ws_bulk_new_value()`) and variant price rules (`pg_variant_price_compute()`, `pgPriceRuleCompute()`) (#20151).
- An amount typed for such a change with a fraction is refused (`pg_products_mass_price_refusal()`); a percentage may have one. The Catalog Manager's price box is refused too and shows ¥3,300 without decimals.
- Before, a variant rule's 2,198.90 filled the table and the save then refused it.

## A contact group's minimum order?
- Refused by `pg_minimum_order_refusal()`; the range sentence starts at 1 instead of 0.01. The edit screen is its only door: no create form, API or import sets it.

## What is left as it was?
- The API stores what it is sent. The offer's check sits in the editor (`_pg_offer_fraction_errors()`), as the API shares `_pg_offer_validate()`.
- The unit price of a hand-made ERP invoice (below one yen is normal trade); its totals are whole.
- A payment that pays an order's refund back from the ERP follows what the order was charged.
- Kuwaiti dinar and the other three-decimal currencies have a rule of their own: [[three-decimal-currencies]].
- A price the Workspace sets to a given figure is stored as sent, like the API's.
- Not covered: marketplace pricing settings, opening costs.

## Tests?
- `tests/whole_unit_typed_amounts_test.php` runs a yen, a euro and a dinar shop, each in a PHP process of its own.

Related: docs/memory/commerce/own-currency-whole-units.md, docs/memory/commerce/whole-unit-currency-printing.md
