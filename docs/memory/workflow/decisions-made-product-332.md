---
name: decisions-made-product-332
description: Decisions made, product part 332 (2026-12-23 and 24), owner: a shop may state its prices with the tax inside; who pays what, a running shop, where a new installation starts with it (polls 408 to 474)
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-331.md`.
- Built by the plan `plans/shop-prices-with-tax.md`. Lines marked "Architect" are the architect's settlement, not the owner's word.

## May a shop state its prices with the tax inside? (owner, 2026-12-23, agent channel poll 408)
- Before: a price is stored without tax and the checkout adds it; a shop shows 129.00 and asks 153.51. No setting changes it.
- Owner (2026-12-23): "Bu seçmeli olsun mağaza ayarlarından". A setting of the shop, off on every running site.
- Architect: with it on the price typed is the price paid and the tax is worked out of it. No second price is kept or worked out for show, so lists, search, price filters, feeds and structured data say what the cart asks.
- This changes `commerce/tax-automatic-rules.md` ("a price stays net, the tax on top") for a shop that turns it on.

## What does a running shop's price become when it turns the setting on? (owner, 2026-12-24, agent channel poll 415)
- Owner (2026-12-24): "Rakamlar aynı kalsın". No price is rewritten: the figures become the price paid.
- Not chosen: a screen that offers to raise every price by its tax; tax always added.
- Architect: placed orders and running subscriptions keep the rule they began under; an open cart follows at its next pass.

## What does a buyer who pays no tax pay? (owner, 2026-12-24, agent channel polls 416 and 425)
- Poll 416 was not clear to him ("bunu anlamadım ciddi bir konu gibi geldi şu anda sorun mu var bunda"); asked again as 425 with one example: 5,499.00 with 20 % inside, 4,582.50 without.
- Owner (2026-12-24): "Vergisiz fiyatı ödesin: ₺4.582,50". A buyer who pays tax pays the typed price whatever their country's rate; a buyer who pays none (a sale abroad, an exempt firm) pays it less the tax inside.
- Not chosen: everybody pays the typed price.
- Architect: the tax taken out is at the shop's own rate; the buyers it holds for are named in `plans/shop-prices-with-tax-rules.md`.

## Where does a new installation start with it? (owner, 2026-12-24, agent channel poll 474)
- Owner (2026-12-24): "ABD ve Kanada dışında her ülkede". A site installed for any country but the United States and Canada starts with the setting on.
- Asked twice. Poll 417 (2026-12-23) offered Türkiye and the EU, off everywhere or on everywhere, and he took "Türkiye ve AB'de vergi dahil başlasın"; poll 474 named the other countries where a consumer price is stated with its tax and replaces that answer.
- Not chosen: Türkiye and the EU only; all of Europe and Türkiye.
- Architect: the two countries are one list in one function, so a country joins or leaves by one line. In a country with no tax zone the setting changes no amount.

## What did the architect settle inside these? (2026-12-24)
- A fee that carries no tax today (shipping, surcharge, form fee) stays out; tax on the shipping fee is a question of its own.
- One setting for the whole shop, not one a market.
- The texts name no country's tax: "Tax included", "Includes tax".

Related: docs/memory/workflow/decisions-made-schema-100.md, docs/memory/plans/shop-prices-with-tax.md, docs/memory/commerce/tax-automatic-rules.md
