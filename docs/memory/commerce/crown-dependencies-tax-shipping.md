---
name: crown-dependencies-tax-shipping
description: Jersey, Guernsey and the Isle of Man (JE, GG, IM) in a new site's country list; the Isle of Man alone is taxed as the United Kingdom; a running site adds them by hand
module: forms, product_customs, shipping, install_seed
---

## What was ruled?
- Architect (2026-12-29): a new site's country list holds Jersey, Guernsey and the Isle of Man, and all three stand in the shipping zone the United Kingdom stands in, because UK carriers sell them as one area.
- Architect (2026-12-29): the Isle of Man alone is taxed as the United Kingdom, because UK VAT is charged there; British VAT is not applied to Jersey and Guernsey, which are outside it.
- Architect (2026-12-29): a running site gets no rows from an update, because its country list is its owner's; the release notes say how a country is added by hand ([[release-notes-lines-open-2]]).

## How does the Isle of Man get the UK's tax?
- `pg_country_taxed_as()` answers `GB` for `IM`. `pg_zone_address_zone_ids()` asks it only for tax and only when no tax zone lists the Isle of Man; a tax zone that does list it wins, so a shop can still set its own.
- It is a rule of the reader, not only of the shipped lists: a UK shop makes its tax zone by hand and names the United Kingdom alone, so its Isle of Man buyers would have paid no VAT.
- Jersey and Guernsey have no such answer: they are taxed only where a tax zone names them.

## And shipping?
- By the lists alone. A new site's International zone holds the three beside GB. An address in no shipping zone is refused at checkout, so a shop that forgets them hears of it.

## What else follows?
- A parcel between the United Kingdom and the Isle of Man needs no customs form (`pg_label_customs_needed()`), being one customs area; one to Jersey or Guernsey does.
- The three write their addresses as the United Kingdom does: "County", "Postcode", and "JE23AB" tidied to "JE2 3AB" ([[address-labels-by-country]]). A postcode is required.

## How was it tried?
- A new site with a tax zone of 20 % on the United Kingdom alone, one order to each of St Helier, St Peter Port, Douglas and Leeds up to the order preview (#23552): the first two paid no tax and read "No tax: delivered to Jersey, outside the shop's tax area.", Douglas and Leeds paid 20 %, all four were offered the International method.

Tests: `tests/crown_dependencies_test.php`.

Related: [[address-labels-by-country]], [[uk-shop-hunt]].
