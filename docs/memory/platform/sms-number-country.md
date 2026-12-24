---
name: sms-number-country
description: pg_sms_number() by country: a phone number typed without a country code is read by the contact's own country, else the shop's; Turkey's rule stays; where the calling codes come from
module: sms
---

## Which country is a number without a country code read by?
- `pg_sms_number($input, $country)` (`includes/fn/sms.php`): the contact's own country, else the shop's. A number written with `+` or `00` keeps its own code.
- Turkey's rule (`05xx…`, `5xx…`, `90 5xx…`) counts for Turkey only.
- The calling codes and trunk prefixes are `pg_ad_conversion_calling_codes()`, the one table (`api/ad-conversions-phone.md`).

## Why?
- Symptom (issue #19963): a contact of a UK shop kept as `07911 000 111` was left out of an SMS campaign and counted nowhere, and a ten-digit local number starting with 5 became a Turkish mobile in every country.

Related: docs/memory/platform/sms-campaigns.md, docs/memory/platform/sms-marketing-kind.md, docs/memory/api/ad-conversions-phone.md
