---
name: ad-conversions-phone
description: How Meta and TikTok events normalise the buyer's phone: the billing country's calling code for a number typed the local way, trunk prefixes, what stays as typed (#13809)
module: ad_conversions
---

## Which digits are hashed?
- `pg_ad_conversion_phone_digits($phone, $country)` (pure, `includes/fn/ad_conversions.php`): the digits with the country code. Meta hashes them alone (`pg_ad_conversion_hash_phone()`), TikTok with a leading + (`pg_ad_conversion_tiktok_hash_phone()`). Fewer than 7 digits: no phone.
- A number written with + or 00 keeps its own code; a trunk 0 written right after the billing country's own code is dropped (`+90 (0532) …` → `90532…`).
- A number typed the local way gets the billing country's calling code: its trunk prefix is dropped (`0532 123 45 67`, TR → `905321234567`); a number already starting with the code is kept; any other number gets the code in front.
- Without a known country (empty, or a name no lookup resolves) the digits stay as typed, as before #13809.

## Where do the codes come from?
- `pg_ad_conversion_calling_codes()`: ISO code → `code[/trunk|trunk]`. No trunk part means trunk 0. North America (US, CA and the Caribbean NANP members) `1/1`; RU, KZ `7/8`; HU `36/06`; BY `375/80|8`; LT `370/0|8`; TM `993/8`; Italy, San Marino, Vatican and Côte d'Ivoire `code/` (no trunk: their numbers keep the leading 0).
- The billing country is stored as a code, or a name on imported orders: `pg_ad_conversion_country_code()` reads it through `pg_sales_map_country_code()` (`includes/sales_map.php`), in `pg_ad_conversion_order_row()` and `pg_ad_conversion_tiktok_order_phone()`.

## What can still be wrong?
- A local number without its trunk that happens to start with the calling code is taken as international, e.g. an Italian mobile `393 …` or a German `4921 …` typed without 0. Those were hashed as typed before as well.

## Why?
- Meta wants the digits with the country code and no leading zeros (`meta-capi-facts.md`), TikTok E.164 (`tiktok-events-facts.md`). A Turkish `0532 …` was hashed as `0532…` and matched no account, keeping Event Match Quality low for the phone (issue #13809).
