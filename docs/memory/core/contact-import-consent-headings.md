---
name: contact-import-consent-headings
description: Which heading of a contact or user import is the consent column: read in every language the import knows; dates, sources, statuses and SMS are not it; a heading that asks the opposite; several columns
module: contact_import_consent, contact_import
---

## What is the rule?
- An imported contact is opted in only by a clear yes, and the consent column is read in every language the import knows: English, Turkish, German, French, Spanish, and for this column alone Italian, Portuguese and Dutch. Import Contacts and Import Users share it.

## How is a heading recognised?
- `pg_contact_import_consent_heading()` (`includes/fn/contact_import_consent.php`) answers `asks`, `refuses` or nothing. It builds the heading from word lists by language (`pg_contact_import_consent_words()`): a topic alone (Newsletter, Bülten, Nieuwsbrief), a first word with links and a topic or channel (Accepte de recevoir la newsletter), or a topic or channel with a last word (E-Mail-Einwilligung). A trailing "(ja/nein)" is dropped.
- The match is of the whole heading. A new wording is a word added to the right list, not a new rule.
- The bare "Consent", "Einwilligung", "Consenso" and their like count, as the import has one consent. "Marketing", "Subscription", "Abonnement" and "Permission" alone do not: they name other things too.

## Which headings are left unknown on purpose?
- Another consent: SMS, telephone, WhatsApp, data protection (GDPR, KVKK). The import has no column for them; the result names them.
- What is about the consent: its date, time, source, IP or status.

## What of a heading that asks the opposite ("Unsubscribed", "Keine Werbung")?
- It is read turned round, one way only: a yes, or its own words again ("Unsubscribed"), is a no for the address. An empty cell, a dash or a no is not a consent: another consent column decides, or else the screen's switch, which is still asked.
- A cell that is neither (a date) opts nobody in and is named with its line.
- A status word such as "denied" is unclear there: `pg_opt_in_answer($cell, true)` reads only a written yes or no.

## What if a file has several consent columns?
- All are read (`pg_contact_import_consent_values()`): a no in any of them is a no, then an unclear opposite cell opts nobody in, then one clear yes is a yes. None is named as repeated.

## Why are the Italian, Portuguese and Dutch cell words not in pg_yes_no_words()?
- That list is the panel's languages, for the product and Workspace table imports as well. sim, não, nee and sì stand in `pg_opt_in_plain_words()`, which only the consent reads.

Related: docs/memory/core/contact-import-opt-in.md, docs/memory/core/import-users-opt-in.md
