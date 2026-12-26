---
name: install-region-own-states
description: The region files of Australia, Switzerland, Canada and India: GST 10 %, VAT 8.1 %, Canada's GST or HST by province and its provincial taxes as data, sources, listed states, why IN has no tax
module: install_region
---

## What does a new site in these countries start with?
- Australia and Switzerland: their currency, one tax zone holding the whole country, one shipping zone and one sample "Standard Shipping" (10 dollars, 7 francs), as `de.php` has it.
- Canada: currency, time zone, states and 13 tax zones, one a province or territory, named as it is, with the GST or HST alone by name. No shipping zone or method: the installer says "the GST or HST of each province" and that shipping is set up later.
- Owner (2026-12-26, poll 546; `workflow/decisions-made-product-391.md`): a new shop charges the federal tax alone; the province's own (PST, RST, QST) is due only from a shop registered there. It is data in `ca.php` (`provincial_taxes`, with `page` and `read`), written into no zone. All Tax Zones names each with its rate ("Registered for a provincial sales tax? …") while a zone of that province has one tax at no more than its first rate (`pg_tax_zone_provincial_text()`).
- India: currency, time zone and states only. Its tax hangs on the goods and on the seller's own state (CGST and SGST, or IGST), so no rate is written: a rate nobody read is worse than none. The installer says "Taxes and shipping are set up after installation.", and "Set up your site" lists "Taxes and shipping" (`ui/launch-journey-taxes-shipping.md`).
- Before, Australia and Switzerland had no tax and could not sell a shipped product, and Australia, Canada and India offered no state at the checkout.
- The time zone is the browser's; without one Sydney, Zurich, Toronto, Kolkata (`countries.php`).

## Which rate, and from where?
- Australia 10 %: ato.gov.au, "How Australian GST works" ("The Australian GST rate is 10%"), 2026-12-24. The page answers automated readers with 403: open it in a browser when the rate is checked.
- Switzerland 8.1 %: estv.admin.ch, "VAT rates Switzerland" ("The normal rate is 8,1 %"), read 2026-12-24.
- Canada: canada.ca, the Canada Revenue Agency's table "GST/HST and PST rates" (address in `ca.php`; page modified 2025-04-01), read 2026-12-25: GST 5 %; HST 13 % Ontario, 14 % Nova Scotia, 15 % New Brunswick, Newfoundland and Labrador, Prince Edward Island; PST 7 % British Columbia and Manitoba, 6 % Saskatchewan, 9.975 % Quebec.
- That table calls each provincial tax PST; the file writes QST and RST. canada.ca and revenuquebec.ca do not answer a cloud session's curl: read them in a browser. British Columbia, Manitoba and Ontario say the same on their own sites.
- No list in the code holds these rates: a change is made in the file by hand. A running site keeps its own row.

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
