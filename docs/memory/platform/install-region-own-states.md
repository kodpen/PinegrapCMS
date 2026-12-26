---
name: install-region-own-states
description: The region files of Australia, Switzerland, Canada and India: GST 10 % and VAT 8.1 % with their sources, whose states are listed, why CH has no cantons and CA and IN no tax
module: install_region
---

## What does a new site in these countries start with?
- Australia and Switzerland: their currency, one tax zone holding the whole country, one shipping zone and one sample "Standard Shipping" (10 dollars, 7 francs), as `de.php` has it.
- Canada and India: currency, time zone and states only. The tax hangs on the province or state (GST with a provincial tax; CGST and SGST, or IGST), so no rate is written, and no zone or method either: a rate nobody read is worse than none. The installer says "Taxes and shipping are set up after installation.", and "Set up your site" lists "Taxes and shipping" (`ui/launch-journey-taxes-shipping.md`).
- Owner (2026-12-24): a tax zone will hold any number of named taxes (plan `named-tax-parts`); Canada's rates by province come as a step of that plan. Owner (2026-12-26, poll 546): that step writes Canada's 13 zones with the federal tax alone, and the shop adds a provincial sales tax where it is registered (`workflow/decisions-made-product-391.md`); until it lands the line above holds for Canada too.
- Before, Australia and Switzerland had no tax and could not sell a shipped product, and Australia, Canada and India offered no state at the checkout.
- The time zone is the browser's; without one Sydney, Zurich, Toronto, Kolkata (`countries.php`).

## Which rate, and from where?
- Australia 10 %: ato.gov.au, "How Australian GST works" ("The Australian GST rate is 10%"), 2026-12-24. The page answers automated readers with 403: open it in a browser when the rate is checked.
- Switzerland 8.1 %: estv.admin.ch, "VAT rates Switzerland" ("The normal rate is 8,1 %"), read 2026-12-24.
- No list in the code holds these two rates: a change is made in the file by hand. A running site keeps its own row.

## Which states are listed?
- Australia: 8, Australia Post's abbreviations. Canada: 13, Canada Post's names and symbols, in English on every site.
- India: 28 states and 8 union territories. An address prints a state's code and an Indian one writes the name in full, so the code is the name, as in `es.php`.
- Switzerland: none. Its addresses name no canton (Swiss Post), and a listed one would have to be picked by every buyer (`commerce/checkout-state-list.md`), as in Germany and France.

## Which places are left out?
- Norfolk, Christmas, Cocos and Heard Islands and Liechtenstein are countries of their own in the list and in neither zone. Liechtenstein charges Swiss VAT: a shop that sells there adds LI to both zones.
- Samnaun is outside the Swiss VAT area but has no code of its own: it pays the Swiss rate.

## How was it checked?
- `tests/install_region_own_states_test.php`; installed through the screen on a sandbox, one order in Australia and Switzerland (tax is not charged on the shipping fee).

Related: docs/memory/platform/install-region-files.md, docs/memory/platform/install-region-euro-countries.md, docs/memory/platform/install-region-built.md
