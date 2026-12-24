---
name: install-region-own-states
description: The region files of Australia, Switzerland, Canada and India (regions/au.php, ch.php, ca.php, in.php): GST 10 % and VAT 8.1 % with their sources, states and cantons, why CA and IN start without tax
module: install_region
---

## What does a new site in these countries start with?
- Australia and Switzerland: their currency, one tax zone holding the whole country, one shipping zone and one sample "Standard Shipping" (10 dollars, 7 francs), as `de.php` has it.
- Canada and India: currency, time zone and states only. The tax hangs on the province or state (GST with a provincial tax; CGST and SGST, or IGST), so no rate is written, and no zone or method either: a rate nobody read is worse than none. The installer says "Taxes and shipping are set up after installation.".
- Before, Australia and Switzerland had no tax and could not sell a shipped product, and all four offered no state at the checkout.
- The time zone is the browser's; without one Sydney, Zurich, Toronto, Kolkata (`countries.php`).

## Which rate, and from where?
- Australia 10 %: ato.gov.au, "How Australian GST works" ("The Australian GST rate is 10%"), 2026-12-24. The page answers automated readers with 403: open it in a browser when the rate is checked.
- Switzerland 8.1 %: estv.admin.ch, "VAT rates Switzerland" ("The normal rate is 8,1 %"), read 2026-12-24.
- No list in the code holds these two rates: a change is made in the file by hand. A running site keeps its own row.

## Which states are listed?
- Australia: 8, Australia Post's abbreviations. Canada: 13, Canada Post's names and symbols, in English on every site. Switzerland: 26 cantons by official abbreviation, each named in its own languages ("Valais/Wallis").
- India: 28 states and 8 union territories. An address prints a state's code and an Indian one writes the name in full, so the code is the name, as in `es.php`.
- A country with states asks for one at the checkout (`commerce/checkout-state-list.md`): a Swiss buyer picks a canton, and the address reads "8001 Zürich ZH".

## Which places are left out?
- Norfolk, Christmas, Cocos and Heard Islands and Liechtenstein are countries of their own in the list and in neither zone. Liechtenstein charges Swiss VAT: a shop that sells there adds LI to both zones.
- Samnaun is outside the Swiss VAT area but has no code of its own: it pays the Swiss rate.

## How was it checked?
- `tests/install_region_own_states_test.php`; installed through the screen on a sandbox, one order in Australia and Switzerland (tax is not charged on the shipping fee).

Related: docs/memory/platform/install-region-files.md, docs/memory/platform/install-region-euro-countries.md, docs/memory/platform/install-region-built.md
