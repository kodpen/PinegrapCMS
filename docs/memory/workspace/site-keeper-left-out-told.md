---
name: site-keeper-left-out-told
description: The step "Permission" of the Site keeper: when "no right to send e-mail" is not shown among what was left out, because the keeper's own report goes by e-mail (site_keeper_left_out.php) [decision]
---

## Why does a card not say that it has no right to send e-mail?
- Architect (2026-12-30): what is left out never contradicts the row "How I tell you" of the same screen. The keeper's report to the person is the site's own mail, not a right of the assistant, so such an item is not drawn. The assistant is not asked again and the stored plan is not changed.
- Before, 11 of 15 plans that publish carried the item in "What was left out, and why" while the row said "By e-mail at once"; a person thought that no news would reach them.

## When is an item not drawn?
- `ws_keeper_left_out_shown()` (`includes/workspace/site_keeper_left_out.php`) is asked for every duty before the step draws it. All three have to hold:
- The plan has an address to report to (`report_to`). Both ways of telling go by e-mail, "at once" and the summary; with the summary an item that denies a mail "at once" is true and stays.
- The duty's own words ask for a mail to their writer ("tell me by e-mail") and name nobody else a word could go to (`ws_keeper_mails_only_me()`: customers, a team, a supplier, an accountant, a courier, guests, "whoever", "someone" …; the verb "write" is not among them, as publishing duties write articles). A duty that is to thank each buyer by e-mail really lacks that right, and its item may use the very same sentence.
- The item says only that (`ws_keeper_denies_mail()`): `cannot` is free text with no code beside it, so each word has to be in the closed list of one language (en, tr, de, es, fr). One word more, "newsletter", "customers", "publish", and it stays.
- A duty that cannot be done keeps its last reason, as nothing else says why.

## What does it not catch?
- An item that names the report in other words ("no channel for notifications"), adds a further reason, or is written in a sixth language; a duty whose words ask for the mail in a way the list does not know, or that name customers, visitors or a team at all. In doubt the item is shown.
- The other way round: a duty that asks for "tell me by e-mail" and for mail to somebody the list of others does not know. A true item is then hidden; the word is added to `$others`, with a line in the test.
- "Cannot be done" on the running screen shows a duty's first reason as it is stored.

Tests: `tests/site_keeper_left_out_test.php`.

Related: docs/memory/workspace/keeper-permission-step.md, docs/memory/workspace/site-keeper-report.md
