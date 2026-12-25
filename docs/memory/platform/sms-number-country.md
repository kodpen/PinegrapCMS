---
name: sms-number-country
description: A phone number typed without a country code (#19967): read by the contact's country, else the site's; Turkey's rule; whose yes and no count; unreadable numbers in a campaign
module: sms
---

## Which country is a number without a country code read by?
- `pg_sms_number($input, $country)` (`includes/fn/sms.php`): the person's own country, else the site's. `$country` is a stored value (code or name) or several in order; a contact: `pg_sms_contact_countries($row)` (home, then business); an order: `billing_country`; an ERP account: `country_code`. With `+` or `00` a number keeps its own code. `pg_sms_number_read($input, $country, $site)` is the pure part.
- A caller that knows no country (a booking, a walk-in queue number, a back-in-stock request, a typed flow number, a test number) takes the site's.
- Codes and trunk prefixes: `pg_ad_conversion_calling_codes()`, the one table (`api/ad-conversions-phone.md`). `pg_sms_number_local()` adds lengths: North America exactly ten digits; an Italian `393…`, an Indian `91…` of ten digits is local, not a number with its code.

## When is a number Turkish?
- `05xx…`, `5xx…`, `90 5xx…` (ten digits from the 5): for a Turkish contact anywhere, and for EVERY contact of a site in Turkey or of a site whose country cannot be told, also one with a foreign address: a Turkish mobile on a contact living in Germany is common. The cost: a US contact of a Turkish shop kept as `555 123 4567` without +1 is read as Turkish.

## Which country is the site in?
- `pg_sms_site_country()`: the organization's country; not while its address is still the sample (an old site carries "USA" nobody chose), then the base currency's (TRY → TR), then the default country of the address forms.

## Whose yes and whose no count for a number?
- A yes: only of a contact whose number reads as exactly this number. A no (consent log or İYS): of every contact whose stored text can be this number under any country's rule (`pg_sms_number_near()`), so a refusal holds when the reading changes. Such a near no only keeps the text back, with a sentence of its own; it is never written or told as the refusal of the contact whose number it is. `pg_sms_marketing_permissions_of()` (pure).
- `pg_sms_number_variants()` therefore lists the national forms of every country; a row found by them is confirmed with its country before it counts.
- A stop word is written for the contacts the number is of; when it is nobody's, for those it can be of (one or two: a short or broken number is no form of any). A campaign's excluded group leaves out a number by any form, and a merge of contacts keeps a refusal by any form.
- İYS: Turkish numbers only. Pushed is a number read by its own country (`pg_iys_push_row_read()`); a pulled change goes to every contact whose text is the Turkish number.

## What happens to a number that cannot be read in a campaign?
- The SMS campaign screen says how many contacts have one and names the first twenty with a link (`pg_sms_campaign_unreadable_html()`; names only of contacts the person may open), before sending and beside the Result; the activity log's line of the queued campaign has the count. No column keeps it: the screen reads the contacts as they are now. The API says the count: [[api-sms-campaign-write]].

## What must a caller never do?
- Pass digits kept as E.164 (`waiting_tickets.phone`, `sms_outbox.recipient`, `customer_phone`) without `pg_sms_dial()`: bare, they get the site's code in front of their own.

## Why?
- Symptom (issue #19963): a contact of a UK shop kept as `07911 000 111` was left out of an SMS campaign and counted nowhere, and a ten-digit local number starting with 5 became a Turkish mobile in every country.
- Stored numbers stay as typed. `+44 (0)7911…` is read without its bracketed 0 (`pg_sms_number_bracket_zero()`; Italy keeps it), `+4407911…` as typed.

Tests: `tests/sms_number_country_test.php`.

Related: docs/memory/platform/sms-campaigns.md, docs/memory/platform/sms-marketing-kind.md, docs/memory/platform/iys-sms-channel.md
