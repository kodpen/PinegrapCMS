---
name: install-country-hunt
description: Bug hunt of the installer's country question (2026-12-28): what a new site really has in twelve countries against what the first step promised, what was fixed, what read clean, what is left
module: install_country, install_region
---

## What was fixed (PR #22473)?
- A Spanish site stopped while its tables were loaded, with every country and design ([[currency-sign-spanish-country]]).
- "Tax included" and four more notes beside a price were English on German, Spanish and French shops.
- A Spanish-speaking shop in the Americas wrote 129.00 $; its ERP invoice form had totals with a comma under boxes with a point.
- Canada's line under the Country field was partly English in French, German and Spanish.
- A browser that gives India's, Buenos Aires' or Indiana's zone by its old name (Asia/Calcutta) left that name on the site.

## How was it walked?
- Each site was installed in a browser with a store template; then the first step's line, the Summary, the database, the cart, the checkout, an order without a card, the receipt and the panel were held against each other.
- Türkiye, Germany, the US, Canada (French), India, Japan, Singapore, Kuwait, Denmark (Turkish), Switzerland (French), the UK, the Emirates, Mexico (Spanish).

## What read clean?
- Currency, tax zones, shipping, time zone, default country, date and clock, tax name, cookie consent: as the line and the Summary said.
- Checkout: a state list where the country has one, a free box that is not required elsewhere; no postcode asked in Kuwait; ¥129 and KWD 129.000.
- Bank account form: IBAN or account number, and the bank code's name by country.
- Back and another country, another language after the country, a reload, a wrong database password, a load that broke and "Try again", no JavaScript, 390 px.
- A backup restored after Japan was picked: the field and its Summary lines go, the site keeps the backup's country, currency and time zone.

## What is left?
- #22503: the US shop's sample carriers ship free. #22504: the checkout legal documents follow the language, not the country.
- A template's sample products have one figure in every currency but the lira (129 dollars, 129 yen, 129 dinars): sample content.
- Without JavaScript, a first step that comes back with a fault is partly in the browser's language.

Related: docs/memory/platform/install-country-field.md, docs/memory/platform/install-region-files.md, docs/memory/platform/install-wizard-hunt.md
