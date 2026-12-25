---
name: address-written-differently-hunt
description: Bug hunt (#18513): one e-mail address or phone number written in other ways (pasted marks, İ, a + in a link, 0532 / +90 / 0090): what reads it, what was clean, what is left
module: pasted_address
---

## How is a pasted address or number read?
- `includes/fn/pasted_address.php`: `pg_email_address_pasted()` drops invisible characters (`\p{Cf}`) and edge spaces of any kind and reads İ as I (also the `i` + U+0307 a browser's lower-casing, such as the panel's e-mail mask, makes of it), only when the whole text is then one address; `pg_phone_number_pasted()` also makes long dashes plain; `pg_email_address_from_query()` turns one space before the `@` back into the `+`.
- Callers: `liveform::add_fields_to_session()` (every form; never a field with `password` in its name; the `+` only for a field with `mail` in its name that came by link), the Add and Edit Contact screens (`pg_contact_form_email()`), the stock notice, the booking widget, the walk-in queue, ad conversions.
- A dotless ı and a typed space inside an address are not guessed at: the validation refuses them.
- Symptom: a copied address was refused as not valid with nothing wrong to see.

## Which numbers does `pg_sms_number()` read?
- Which country a number without a code is of: `platform/sms-number-country.md`.
- Also ones with long dashes, direction marks and zero-width characters, and `90 0532…`. `pg_sms_number_sql()` strips the same list (`pg_sms_number_separators()`) from a column.

## How does a panel search find a phone?
- `pg_phone_search_digits()` (`includes/fn/sms.php`): seven digits or more, without +90 / 0090 / 0. `pg_phone_search_national()` also drops any other country's code; `pg_phone_search_column()` and `pg_phone_search_or_sql()` look for that part. The order list's phone boxes and the order report still ask by the digits alone.
- Used by the Contacts search and its three phone filters. Fewer digits are looked for as typed.

## What does `?email=` of the API accept?
- `GET /customers`, `/orders`, `/users` and a contact group's members: spaces around it are dropped and an unencoded `+` is found.

## What was read and is clean?
- E-mail lookups in SQL (the collation ignores letter case and spaces at the end), one-click unsubscribe, the opt-out at campaign send time, İYS lookups, sign-up duplicate checks, API and import writes (trimmed).

## What is left?
- An address with a dotless ı is refused without naming the letter (#18519).
- A number typed with spaces in the Contacts search box is one word since #18597 (`ui/list-search-phone-number.md`). Ctrl+K finds an order by its phone (`workspace/order-search-own-address.md`), a contact not.

Related: docs/memory/platform/sms-provider-layer.md
