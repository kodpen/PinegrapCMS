---
name: install-region-states-data
description: The states a new site lists: its own country's alone, from Google's address data, else ISO 3166-2; codes, names in two scripts, how a country is added, what a running site keeps
module: country_states, install_region
---

## Which states does a new site list?
- Its own country's, and no other's; the United States' only in the United States (architect 2026-12-24). Before, every site had the US list beside its own.
- `pg_install_region_filled()` takes them from `pg_country_states()` where the region file lists none. A file's own list wins: AU, CA, US (same codes as the data), ES and IN (newer), TR (81 provinces).

## Which countries have a list, and by which rule?
- First Google's address data: the countries whose `require` holds `S` and that have a list there: AU, BR, CA, CN, ES, HK, ID, IN, IT, JM, JP, KN, KR, KY, MX, NR, SO, SV, TW, US, VE. The `require` is the Java file's, which `address_order.php` is built from too; the text file with the lists has an older one.
- Then ISO 3166-2, where the data has no list and a carrier or a tax paper of the country names the subdivision: RO (41 counties, Bucharest), AE (seven emirates).
- No list, the state stays a text box: AS, CO, CR, FM, HN, IQ, MH, MP, PF, PG, PW, RU, UM, VI (required, not listed), VN (listed as before its merger of 2025-07-01) and every other country.
- A country is added by a data file, no code: a row block in `includes/geo/country_states_more.php` with its source in the head.

## Where do the files come from?
- `includes/geo/country_states.php`: written by `tools/build_country_states.php` from google/libaddressinput (CC-BY 4.0; commit and day in its head), never by hand. China's list leaves out Taiwan, Hong Kong and Macau, countries of our table; Indonesia gets its five newest provinces; four names are today's (MX, TW). Each has its source in the tool. Venezuela's Distrito Federal and Vargas stay as the data has them (no official page could be opened).
- `includes/geo/country_states_more.php`: the ISO lists, by hand.

## What are the code and the name?
- Code: what an address of the country holds and prints (SP, RM, 東京都, Dubai), not the ISO number; Romania's is the ISO letters (CJ, B). A renamed state keeps the data's code (Mexico City: D.F.).
- Name: the country's own, with the Latin form in brackets: "東京都 (Tokyo)", "دبي (Dubai)". `pg_state_name_parts()` reads the two; brackets after a Latin name ("Virgin Islands (US)") are part of it.
- Either name finds the state: `pg_state_name_is()` (address book, profile, checkout, `erp_state_code()`), its twins `named()` in `pg_sa_state_script()` and `pg_addr_suggest_script()`. An order's zone is found the same way (`ui/states-add-listed.md`).
- An address in Latin letters prints the Latin name (`pg_state_in_script()`); else one picked prefecture turned it into the Japanese order.

## In which order does a pick list stand?
- `pg_state_rows()`: the page language's alphabet, by the Latin name. On a page in Japanese, Chinese or Korean, states in two scripts keep the data's order (Japan's: north to south).

## Why not every country's list on every site?
- A listed country makes the state required at the checkout. And weight, on the Online Store's checkout: 180.5 KB with the own and the US list, 205 KB with twenty (41.0 and 46.7 KB compressed).

## What about zones, and a running site?
- No zone names the new states: one that lists the country alone covers the whole country (`commerce/zone-whole-country.md`).
- A running site gets nothing from an update, and no row of its list is renamed; it takes a list by a press (`ui/states-add-listed.md`).

## How was it checked?
- `tests/country_states_test.php`, `tests/install_region_*_test.php`.

Related: docs/memory/platform/install-region-files.md, docs/memory/platform/install-region-own-states.md, docs/memory/commerce/checkout-state-list.md
