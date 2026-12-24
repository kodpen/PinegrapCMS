---
name: typed-whole-amounts
description: A panel form refuses a fraction typed in a currency without decimals (JPY, KRW, CLP, VND) with a sentence that names the currency; an old stored one still saves; the import rounds
module: order_currency, gift_card_list_edit, zone_list_edit, shipping_method_list_edit, market_prices, store_credit_staff, referral, erp_openings, order_payments_bulk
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

## What is left as it was?
- The API stores what it is sent. The offer's check sits in the editor (`_pg_offer_fraction_errors()`), as the API shares `_pg_offer_validate()`.
- The unit price of a hand-made ERP invoice (below one yen is normal trade); its totals are whole.
- A payment that pays an order's refund back from the ERP follows what the order was charged.
- Kuwaiti dinar and the other three-decimal currencies are kept in hundredths and are asked nothing.
- Not covered: Edit Products (bulk), a contact group's minimum order, marketplace pricing settings, opening costs.

## Tests?
- `tests/whole_unit_typed_amounts_test.php` runs a yen, a euro and a dinar shop, each in a PHP process of its own.

Related: docs/memory/commerce/own-currency-whole-units.md, docs/memory/commerce/whole-unit-currency-printing.md
