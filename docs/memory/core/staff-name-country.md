---
name: staff-name-country
description: A staff member's name on the panel, the Workspace and the chat follows the person's own country (Nagy János), not the site's: the five functions, the column every SELECT reads, what is left
module: files, user_picker, application_reviewers
---

## In which order is a staff member's name written?
- In the order of the business country of the contact the account is linked to, as a contact's (`contact-one-name.md`); with none kept, the site's. Which country puts the family name first: `commerce/address-in-country-order.md`.

## Which function names a staff member?
- `pg_user_display_name($first, $last, $username, $country)` (`includes/fn/files.php`): the name, else the username. Booking settings and agenda, walk-in queue, order proofs, page bundles, Translations activity, History notices, File Manager access and its "changed by" (one query a request, `pg_explorer_editor_name()`).
- `pg_user_picker_text(…, $country)` (`includes/fn/user_picker.php`): "Nagy János (janos)", in every user picker, for a reviewer or a record's sender, and for the people of a data site's table (`pg_data_site_people_named()`).
- `pg_person_name(…, $country)` (`includes/fn/address_order.php`) itself: the account menu (`pg_account_menu()`), whose one query of the person reads the country too, as it is drawn on every panel page.
- `pg_chat_display_name(…, $country)` (`chat.php`): the chat and the dashboard's list of people.
- `ws_display_name($row)` (`includes/workspace/people.php`) reads `business_country` from the row; `ws_people_select()` brings it.
- `$country` is the last argument and may be left out: the site's country is then taken, which is the fault this fixed.

## What must a new caller do?
- Read `contacts.business_country` in the SELECT that reads the first and last name, and hand it on: no query a row. It is read for the name alone and goes into no answer of the API.
- `tests/staff_name_country_test.php` finds the callers itself: a SELECT without the column or a call without the country fails it.

## What did it fix?
- On a site in Türkiye a colleague from Hungary stood as "János Nagy" in these places and as "Nagy János" in Users and Contacts.

## What is left?
- The names visitors read, through `pg_contact_display_name()`: a booking's staff member on the site, the manage page and its mails, the author of a comment.
- The letters of a picture (`pg_initials()`) stay first name, last name; lists sort by the first name.

Related: docs/memory/core/contact-one-name.md, docs/memory/commerce/address-in-country-order.md
