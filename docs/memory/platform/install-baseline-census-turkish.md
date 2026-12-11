---
name: install-baseline-census-turkish
description: Census IB1: turkish_default's rows that differ, sorted into words (IB3), region (IB4) and sample; the open question on zones, shipping methods, country names
---

## Which Turkish rows are words? (IB3's list, `lang()` in the chosen language)
- The 11 `config` texts (`install-baseline-census-config.md`).
- `arrival_dates` 1 and 2 (En kısa sürede, Talep Edilen Varış Tarihi, and their descriptions), `referral_sources` 6, 7, 8, 11, 12 (name and code), `contact_groups` 1, 3, 4, `folder` 1 and 284, `product_groups` 31 (Tüm Ürün Grupları), `zones` and `tax_zones` names, `currencies` 1 name (US Dolar).
- `shipping_methods` names and descriptions (UPS 5 Günlük Yer; codes changed too: UPS-5GUN, FEDEX-BIRGECEDE, PAKET).
- `countries` names: 19 of 240 translated (Afganistan, Arnavutluk…), Turkey itself not; `states` 2 US names (Kaliforniya…).

## Which Turkish rows are region? (IB4's `tr.php`)
- `countries` TR `default_selected` 1 and US 0, transit days swapped (TR 0, US 95).
- `states` 81 provinces on country 233, `code` = the name (İzmir, İstanbul), not the plate number; `zones_states_xref` 143.
- `currencies` 7 TRY (`&#8378;`) as base, the other six with rates against it.
- `zones` 5 Türkiye with `zones_countries_xref` 233; `tax_zones` 2 Türkiye Satış Vergisi 18 % on 81 provinces (the rate is from 2021; KDV is 20 % since 2023-07-10).
- `shipping_methods` 8 ABC Kargo (TR-STANDART, zone 5); `excluded_transit_dates` 2017 and 2018 Christmas.
- `config`: timezone, date and time format, sample address, tax exempt box.

## Which Turkish rows are sample?
- Orders, visitors, contacts, gift cards, the size attribute (38-42), the enabled chair offer, contact group Orders (51), `files` 6 more: `install-baseline-census-sample.md`.

## What does the plan's IB4 file not name? (decision question, IB1 PR)
- IB4's array lists country, states, tax zone, currency, time zone and formats; the measured region also covers `zones`, `shipping_methods` and their xrefs, `excluded_transit_dates` and the countries' default and transit days. Options: (a) the region file carries them; (b) the baseline keeps the English rows (US zones, UPS/FedEx, Texas tax) for every language; (c) the baseline holds none and a shop template or the operator adds them. Recommended: (a).
- IB3's list names no country or state names; 240 countries are language-bound. Options: through `lang()` (240 keys a language) or left in English as the Turkish dump left 221 of them.

Related: docs/memory/platform/install-baseline-census.md, docs/memory/plans/install-baseline.md
