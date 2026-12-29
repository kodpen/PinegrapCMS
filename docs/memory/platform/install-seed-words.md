---
name: install-seed-words
description: IB3: includes/fn/install_seed.php writes a new site's words and its 243 country names through lang() in the Language step's language; site name wins
module: install_seed
---

## What does the seed write?
- `pg_install_seed_write($language, $site_name)` runs `pg_install_seed_statements(pg_install_seed_values(...))` on a database loaded from `includes/install/baseline.sql`; false on the first failed query.
- The words the baseline blanks (`install-baseline-build.md`): the 11 `config` texts; `arrival_dates` AT-ONCE and SDATE (by code); `referral_sources` 6-13 name and code; `contact_groups` 1, 3, 4; `folder` 1 and 284; `product_groups` 31 name, short and full description; `countries` name by code.
- Not written: codes, `address_name` All_Product_Groups, state and province names (proper names), shipping method names (the region file, IB4b), anything region-bound (IB4).
- Beside the words, with the last steps: which custom product fields print for the buyer, the shelf off (`commerce/product-fields-printed.md`).

## Which language does it take?
- Every text is a `lang(array('string' => ..., 'language' => $code))`: a language with a wording file gets its words, a language without one, or a key it lacks, gets English. A code not in `pg_software_language_codes()` is English.
- Texts are written as `array('string' => '...')` literals in `pg_install_seed_rows()` and `pg_install_seed_country_names()`, so `check_lang.php` asks for each one's Turkish.
- A site name typed on the screen (trimmed, not empty) is the `title`; else "My Website".

## Where do the English and Turkish texts come from?
- English: `english_default`'s values, typos fixed (desination, Anoyone, Kyrgystan, Turks and Calicos Is., Northern Marina Islands); "liveSite" became "My Website".
- Turkish: `turkish_default`'s values where the key was new; a key the panel already translated keeps its wording (Requested Arrival Date, Colleagues). "Our Organization" is "Kuruluşumuz", not the dump's "Müşteri Hizmetleri".
- Countries: the 19 names the Turkish dump translated as it has them; the other 221 added with `php tools/tr_add.php --from=<list>`.
- Architect (2026-12-11, agent channel message 1552): the country names go through `lang()`, as the owner asked that everything arrive in the chosen language; the Turkish dump left 221 of the then 240 in English.
- Tests: `tests/install_seed_test.php`.

## Who calls it?
- The installer after loading the baseline (`install-baseline-path.md`); running sites and the classic sample site are not touched.

Related: docs/memory/platform/install-baseline-build.md, docs/memory/platform/install-baseline-why.md
