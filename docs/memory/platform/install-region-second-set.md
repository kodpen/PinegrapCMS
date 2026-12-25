---
name: install-region-second-set
description: The region files of AE, PL, CZ, RO, GR, SA and MX: rate and source, the tax's own word, sample price, shipping days; why Ukraine and Brazil have none
module: install_region, install_country
---

## What does a new site in these countries start with?
- Its currency, one tax zone with the standard rate holding the whole country, one shipping zone and one sample "Standard Shipping", in the shape of `install-region-own-states.md`. The method's columns but the price are `de.php`'s, read from it; Saudi Arabia writes its own.
- Before, these sites had no tax and could not sell a shipped product.
- Only the standard rate: no region file holds a reduced one, and the shop has no "prices include tax" setting yet (plan `shop-prices-with-tax`), so the tax is added at the checkout. No states are listed (their addresses require none: `install-region-states-data.md`); the state box stays free text.

## Which rate, and from where? (all read 2026-12-24)
- AE 5 %: mof.gov.ae, "Value Added Tax (VAT)". PL 23 % (8, 5): podatki.gov.pl, "General VAT rules and rates". CZ 21 % (12): financnisprava.gov.cz, "Popis systému". RO 21 % (11): ANAF's leaflet on Law 141/2025. The EU's table (Your Europe, "VAT rules and rates") says the same for PL, CZ, RO.
- GR 24 % (13, 6): the EU's table. aade.gr and gov.gr answer automated readers with 403; a search engine's extract of the tax office's page gives the same rate.
- SA 15 %: ZATCA, "Guideline for the Retail Sector", issue 3. MX 16 %: SAT, Anexo 3 of the RMF 2026, and article 1 of the VAT act.
- `tests/install_region_second_set_test.php` holds the four EU rates equal to the newest row of the EU list (`commerce/tax-eu-standard-rate.md`). AE, SA and MX are in no list: changed in the file by hand.

## How is the tax named?
- CZ, RO, GR and MX write `erp_tax_name` in the file's `config` (DPH, TVA, ΦΠΑ, IVA): the checkout, the order and the documents print it, in every site language. AE, PL and SA leave it empty: VAT, in the site's language.
- The installer's line under the country says that word too (`pg_install_country_sentence()`, `$word`). It is not in `pg_country_tax_name()`: that would change running shops with an empty box.
- The tax zone's own name is "Greece VAT" through `lang()`, seen in the panel only.

## What is particular to a country?
- Greece: some islands have lower rates (17 % for 24): a tax zone cannot name an island, so an order there pays 24 %.
- Saudi Arabia: the weekend is Friday and Saturday (CLDR `weekData`), so parcels leave Sunday to Thursday: an order on a Friday ships on Sunday. In the Emirates it is Saturday and Sunday.
- Mexico: no border rate; it hangs on the seller.
- Sample prices are near a carrier's own price of 2026, named in each file.

## Which countries have no file?
- Ukraine: zakon.rada.gov.ua gives an empty page and tax.gov.ua a 403, so the 20 % was not read. Architect (2026-12-24): a page that cannot be opened leaves its country out.
- Brazil: architect (2026-12-24), not seeded.

Related: docs/memory/platform/install-region-files.md, docs/memory/platform/install-region-euro-countries.md, docs/memory/platform/install-region-built.md
