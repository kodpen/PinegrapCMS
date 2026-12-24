---
name: decisions-made-product-327
description: Decisions made, product part 327 (2026-12-23/24): owner polls 406 (the installer asks the country) and 407 (bank details from the ERP's bank account); architect: a site never installed
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-326.md`.

## Does the installer ask in which country the shop sells? (owner, 2026-12-23, agent channel poll 406, message 6593)
- Asked: only the language is chosen, and every language but Turkish starts with the United States region; a German installation opened in dollars with Texas sales tax and United States time.
- Owner: "Dil adımı ülkeyi de sorsun". The first step also asks the country, suggested from the language and the browser; the installer keeps five steps. A country with a region file starts with its taxes and shipping; any other with its own currency and time zone and neither.
- Not chosen: "Her dil kendi ülkesini alsın", "Olduğu gibi kalsın, uyarı eklensin".
- It replaces "Not asked: a country field on the installer" of `platform/install-baseline-why.md`. Plan: `plans/install-asks-country.md`. The architect's readings, not his words: the time zone comes from the browser; the command line takes the country as an optional variable.

## Where do a buyer's bank transfer details come from? (owner, 2026-12-23, agent channel poll 407, message 6594)
- Asked: a buyer who chose to pay by bank transfer was told no bank, no IBAN and no time, and the owner had no place to write them, while unpaid orders are cancelled after the set days.
- Owner: "ERP'nin banka hesabından alınsın". No new setting and no schema step: with the ERP on, the buyer is shown the shop's bank account and reads the method as "Bank transfer" ("Havale / EFT"). A shop without the ERP stays as it is.
- Not chosen: a text of its own on Site Settings (the recommended one, a config column); a name and one sentence only.
- The architect's reading: the account is the first active bank account, in the accounts' own order, that carries an IBAN in the order's currency; shown on the payment step, the order page and the order e-mail, with the order's number as the reference and the days when the cancel setting is on.

## What does a site that was never installed answer? (architect, 2026-12-24)
- While `data/config.php` is as shipped (`DB_HOST` not defined) the site's address and the panel's send the visitor to the installer, with a 302 and no error page: nothing has gone wrong yet. Before, the address answered 500 with a red error page.
- A config that names a database is never sent to the installer, whatever its state (`platform/install-existing-site-warning.md`).

## Which note leaves the shipped templates' sample products? (architect, 2026-12-24)
- The sentence written for the owner ("change or remove this sample product") is not in the text a visitor reads; the panel tells the owner. A site that installed a template keeps its text.

Related: docs/memory/workflow/decisions-made-product-326.md, docs/memory/workflow/decisions-made-product-122.md, docs/memory/plans/install-asks-country.md
