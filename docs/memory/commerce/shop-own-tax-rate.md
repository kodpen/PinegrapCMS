---
name: shop-own-tax-rate
description: The shop's own tax rate with no buyer known: its country's zone, else the EU list; who reads it, who stays on the zone, the one marketplace price send, the Tax Zone tile (#19976)
module: tax_shop_rate
---

## What is the shop's own rate?
- What the checkout charges a buyer at the shop's own address that day: the tax zone of its country and state (0 included), else, while "Rates by the buyer's country" is on, the EU list's rate. A shop with neither has none (`false`).
- A product's own rate wins; its Rate Class counts only under the list, as at the checkout (`product-tax-class.md`).
- Reader: `includes/fn/tax_shop_rate.php`, `pg_shop_own_rate($class)` for one rate, `pg_shop_own_product_rate()` for a product.

## Which state does it ask with?
- Architect (2026-12-28, #22456): the organization's state (Site Settings), by code or name, and the checkout's own answer is taken, "no tax" too. One reader, `pg_shop_zone_rate()` (state: `pg_shop_state()`), stands behind this rate, `get_default_tax_rate()` and `erp_store_zone_rate()`, so the counter sale cannot differ.
- No state, or one the country does not have: the whole-country zone, else the oldest zone, and System Status' Tax Zone tile asks for the state while zones name states (`pg_shop_state_wanted()`).
- Symptom: a New York shop whose Texas zone (20 %) was older took 20 % out of its prices for a French buyer, 24.99 for three at 9.99 instead of 27.54.

## Who reads it?
- The marketplace price and its declared VAT (`mp_shop_tax_state()`, `mp_product_tax_rate()`), the tax-off branch of n11 and Trendyol, the repricer. Their product queries must select `tax_class`.
- The cart's tax preview while the order has no address (`cart-tax-estimate.md`).
- The shipping of a buyer who pays no tax (`charges-of-an-untaxed-buyer.md`).
- The rate the product screen shows in an empty Tax Rate, and the API's `default_tax_rate` (`null` without a rate).

## Who stays on the tax zone?
- `get_default_tax_rate()` reads the shop's zone only, never the EU list, and must stay so: the counter sale and `POST /orders` are the store's own sale (`tax-eu-standard-rate.md`).

## What was the symptom?
- A German shop without a tax zone sold at 119.00 on its site and sent 100.00 with VAT 0 to a marketplace; the cart showed no tax and the checkout did (PR #19977).

## Are the listings sent again, once?
- `mp_pricing_tax_key()` is `19.000/7.000` (standard/reduced) under the list, `none` without a rate, so `mp_pricing_requeue_tax_check()` sees the change by itself.
- Only listings whose price changes are sent (`mp_pricing_tax_level()`). A price typed on the listing holds its tax already and goes out as typed, so it is left out, as is a product without tax or with an own rate of 0. When tax itself was switched on or off only the typed prices are left out.
- A shop may have raised prices by hand to cover the VAT, so a note says before the send and for 14 days after how many listings change, how many a price rule marks up and how many have their own price. It stands on the account's card (Marketplaces) and as System Status' "Marketplace prices" tile; both read `mp_pricing_tax_notes()` (`data/temp/mp_pricing_tax_note.json`).
- Prices that move from the oldest zone's rate to the own state's have the same note in its own words (`mp_pricing_tax_from_state()`); a zone's rate changed by hand has none.
- The send is not held for an approval: a changed zone rate is sent by itself too, and two rules for one thing were refused.
- A price raised in the product itself cannot be told from any other, so the note only asks.

## What does the Tax Zone tile of System Status say?
- Shown only when tax is on, the shop's country has no rate and no tax zone lists it, all or by state: Switzerland, Australia, Japan, Türkiye, or an EU country with the switch off. A US shop with zones by state is not warned.
- Saving or deleting a tax zone or a country drops the cached answer.

Related: docs/memory/commerce/tax-eu-standard-rate.md, docs/memory/commerce/marketplace-price.md, docs/memory/commerce/cart-tax-estimate.md
