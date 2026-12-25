---
name: decisions-made-product-333
description: Decisions made, product part 333 (2026-12-24, poll 476): the owner left the tax inside a shipping charge to the architect; a buyer who pays no tax pays the charge without it, as net-base systems do
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-332.md`.

## What did the owner say about the tax inside a shipping charge? (owner, 2026-12-24, agent channel poll 476, message 7470)
- Asked after issue #19881: where charges hold tax (`pg_order_charges_taxed()`), a German shop's 8.40 shipping is 7.06 + 1.34 on its own buyer's invoice, while a reverse-charge company, an exempt buyer and a buyer in Switzerland pay the same 8.40 with no tax on the invoice.
- Owner (2026-12-24, poll 476, under "Other"): "bunu biraz daha prof. ele alalım diğer sistemler nasıl işliyorsa öyle yapalım mimar karar versin".
- So the rule below is the architect's, by his leave; it is not his wording, and he may change it.

## How do other shop systems do it? (read on 2026-12-24)
- Net base: WooCommerce has shipping costs entered without tax and adds the tax of the cart's goods; PrestaShop keeps a carrier's cost without tax and a tax rule on the carrier; Adobe Commerce has a setting whether shipping prices include tax. In these a charge has an amount without tax, and tax is what the buyer's own rate puts on it.
- As typed: Shopify charges the shipping rate as set; its price adjustment for other countries moves product prices alone, and a shop that wants another amount sets a rate for that country.
- What their help pages say in words is the entering and the setting; that an exempt buyer then pays the amount without tax is the architect's reading of the net-base model, not a quoted sentence.

## What is the rule? (architect, 2026-12-24)
- The net base. A charge that holds tax is, for a buyer who pays no tax, the amount the shop's own-country buyer's invoice shows as that charge without tax for the same goods: 7.06 in the case above.
- Which charges: every one `pg_order_charges_taxed()` covers, the shipping and the surcharges alike, so the question does not return for them.
- Who: a recipient whose every goods line is without tax by an exemption, a reverse charge, or an address in no tax zone and no listed country. A recipient with one taxed line pays the charge as typed.
- The rate comes from the one reader of the shop's own rate (`plans/shop-prices-with-tax-rules.md`); one function gives the amount without tax to the checkout, the express order, the preview, the submit, a renewal and the invoice's split, so they cannot differ.
- It does not hang on the prices-with-tax setting: it follows what the charge itself holds. A shop whose charges hold no tax (the United States by default, or the setting "none") sees no change.
- The order stores what was charged; the cart says in one line that the charge is without tax.
- Running sites: the setting is from 2026.4.4, so a shop outside the United States has charged such buyers the full amount. From the update they pay it without its tax, the amount the shop keeps from its own buyers. The release notes say it, and so does the line under Shipping tax in the Commerce settings.

Related: docs/memory/commerce/buyer-pays-no-tax-hunt.md, docs/memory/plans/shop-prices-with-tax-rules.md, docs/memory/workflow/decisions-made-product-332.md
