---
name: install-baseline-steps-2
description: What IB3, IB4a and IB4b of the plan install-baseline write: words and country names through lang(), the region file with zones and shipping methods, the tax rate tr.php takes
---

## What does IB3 write?
- `includes/fn/install_seed.php`: every value of the census's language list (`platform/install-baseline-census-turkish.md`, `install-baseline-census-config.md`) that the baseline keeps, in the language of the Language step: the `config` texts, the names of arrival dates, referral sources, contact groups, folders and the root product group (`platform/install-baseline-build.md` lists them). A value typed on the screen (site name) wins.
- The country names too: all 240 through `lang()`, the Turkish added with `php tools/tr_add.php` in a loop over a list, never by hand; the 19 names the Turkish dump translated are kept as it has them. State and province names are proper names and are never translated.
- Architect (2026-12-11, agent channel message 1552): the country names go through `lang()`, as the owner asked that everything arrive in the chosen language; the Turkish dump left 221 of the 240 in English.

## What do IB4a and IB4b write?
- `includes/install/regions/<country>.php`, one array a country file: `tr.php` from `turkish_default`'s rows, `default.php` from `english_default`'s. `pg_install_region_for_language()`: `tr` takes `tr`, any other language `default`. Every site starts with the rows it starts with today.
- Step IB4a, the file and its loader: the country that is `default_selected` and the countries' transit days, the states, the tax zones with their country and state links, currency, time zone, date and time format, the sample address, the tax exempt box.
- Step IB4b, added to the same file after IB4a has landed: the zones with their country and state links, the shipping methods with their zone links, the excluded transit dates.
- A name in a region file (a zone, a tax zone, a shipping method and its description) is an English text the loader writes through `lang()`; codes are written as the file has them.
- Architect (2026-12-11, agent channel message 1552): the region file carries the zones, shipping methods and transit days too. Not chosen: the English rows for every language (a Turkish site would start with US zones and carriers only), no zones or methods at all (a template's shippable product could not be checked out).

## Which tax rate does `tr.php` take?
- The general VAT rate in force on the day IB4a is written, not the dump's 18 %, the rate of 2021. The worker reads the rate and the date it came into force from the Revenue Administration's own pages (GİB) and names the source in the PR; it is never written from memory.
- A running site and the classic sample site keep their rows.
- Architect (2026-12-11, agent channel message 1552): a new site must not start with a rate that is no longer in force.
