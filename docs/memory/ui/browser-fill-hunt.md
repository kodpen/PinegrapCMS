---
name: browser-fill-hunt
description: Bug hunt of fields a browser or password manager fills by itself (2026-12-23): how to run real autofill, what was fixed, autocomplete tokens of form builder fields, what read clean
module: custom_form, address_autocomplete, widgets_shipping_address
---

## How is a real fill run?
- Playwright's full Chromium (`channel: 'chromium'`): the protocol's `Autofill.setAddresses`, then `Autofill.trigger` on a clicked box. The event `Autofill.addressFormFilled` names each box and what Chrome took it for; an empty one was not recognised.
- A saved sign-in needs a persistent profile with a made-up row in its `Login Data`, and `--enable-automation` taken off. The value shows only after a click or key on the page.
- Chrome's fill sends a trusted plain `Event` named `input` without `inputType`; typing sends an `InputEvent` with one. A script tells the two apart by that.

## Why did a filled state disappear?
- The browser fills country and state together. The country's change rebuilt the state list, and the state it had just written was lost. `pg_sa_state_script()` and `init_country()` (`frontend.src.js`) keep the written state and choose it in the new list by code or name. Pinned by `tests/browser_filled_state_test.php`.

## Why did a saved sign-in land in the member sign-up?
- The sign-up form beside the sign-in form had no `autocomplete`, so its user name and password took the saved ones. Each box now says what it is, set with `$form->set()`, so a site's own layout gets it too. Change Password and Set Password say `current-password` and `new-password`. Pinned by `tests/password_manager_fields_test.php`.

## Why did the address suggestions open over a filled form?
- The suggester took the browser's fill for typing: one request to the provider and an open list over the form. `typed()` in its script lets only typing ask. Pinned by `tests/address_autocomplete_test.php`.

## Which form builder fields carry an autocomplete token?
- Boxes post under row ids, so Chrome has only the label, and it does not know "E-posta". `pg_cf_autocomplete()` gives `email` to every e-mail field and, to a text box or pick list tied to a contact field, that field's token. Custom and billing forms have it; product and shipping forms do not, as they may ask for someone else's details. A designer's own attribute wins. Pinned by `tests/custom_form_autofill_test.php`.

## What read clean?
- With a saved sign-in: the Settings pages, every service page of Connections (its password boxes clicked), users, contacts, orders. Nothing was filled.
- Billing, address book and My Account profile fill rightly from their field names. Of the profile's three phones only the first is filled, which is Chrome's rule.
- `includes/fn/places.php`: the district list stays closed after a fill.
