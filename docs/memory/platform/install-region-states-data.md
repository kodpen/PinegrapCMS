---
name: install-region-states-data
description: The states a new site lists for its own country, from Google's address data: which countries, codes, names in two scripts, why not every country's, what a running site keeps
module: country_states, install_region
---

## Which countries' states does a new site list?
- Its own country's, and the United States' as every site before. Its own when Google's address data (chromium-i18n) names the state (`S`) in the country's `require` and lists them: AD, AU, BR, CA, CN, ES, HK, IN, IT, JM, JP, KN, KR, KY, NR, SO, SV, TW, US, VE.
- AS, FM, GU, HN, IQ, MH, MP, PF, PG, PW, UM and VI require a state too, but the data has no list: their site's state stays a text box.
- Mexico's 32 are listed too, although the data does not require one (`PG_COUNTRY_STATES_ADDED`). Romania and the Emirates have no list. Türkiye keeps its 81 provinces (`regions/tr.php`).
- `pg_install_region_filled()` adds them where the region file lists none of its country's. A file's own list wins: IN (Telangana, Ladakh) and ES (Bizkaia, Gipuzkoa) are newer than the data; AU, CA and US hold the same codes.

## Where does the list come from?
- `includes/geo/country_states.php`, written by `tools/build_country_states.php` from `testdata/countryinfo.txt` of google/libaddressinput (CC-BY 4.0; commit and day in its head). Never by hand.
- Seven names (AD, MX, TW) are corrected in the tool, each with its official source; the codes stay the data's (Mexico City prints D.F.). Left as they are: the codes of Gangwon and North Jeolla (former names), Italy has Sardinia's old and new provinces side by side, Venezuela's Distrito Federal and Vargas (its official pages could not be opened). 台湾, 香港 and 澳门 are left out of China's list: they are countries of their own in the table. A shop corrects a row on All States.

## What are the code and the name?
- Code: the data's key, the text an address of the country holds (SP, RM, 東京都, ANDORRA LA VELLA). Not the ISO number (JP-13): an address prints the code.
- Name: the country's own, with the Latin form in brackets where the data has one: "東京都 (Tokyo)". `pg_state_name_parts()` reads the two; brackets after a Latin name ("Virgin Islands (US)") are part of it.
- Either name finds the state: `pg_state_name_is()` (address book, profile, checkout, `erp_state_code()`), its twins `named()` in `pg_sa_state_script()` and `pg_addr_suggest_script()`. The zone lookup of an order goes by the code alone, as before.
- An address whose street and town are in Latin letters prints the Latin name (`pg_state_in_script()`): else one picked prefecture turned the whole address into the Japanese order.

## In which order does a pick list stand?
- `pg_state_rows()`, asked by every address form: the page language's alphabet, by the Latin name. On a page in Japanese, Chinese or Korean the states in two scripts keep the data's order (Japan's: north to south).

## Why not every country's states on every site?
- A listed country makes the state required at the checkout, for buyers of a country the shop may never have thought of; not listed, they type it in a text box as before.
- Weight, measured on the Online Store template's checkout: 180.5 KB with its own list, 205 KB with all 20 (41.0 and 46.7 KB compressed); each address block carries the list. All States would hold 530 rows instead of some 60 to 175. The installer's cost is no reason (0.1 s).

## What about the zones?
- No zone names the new states: a zone that lists the country and none of its states covers the whole country (`commerce/zone-whole-country.md`), so the region files' zones, "International" and the first zone an owner makes hold every one of them.

## What does a running site get?
- Nothing: the update adds no state. How the list is offered to it is the architect's to settle.

## How was it checked?
- `tests/country_states_test.php`. Installed through the screen in JP, IT, BR, KR and CN, an order to a state inside and one abroad in each.

Related: docs/memory/platform/install-region-files.md, docs/memory/platform/install-region-own-states.md, docs/memory/commerce/checkout-state-list.md
