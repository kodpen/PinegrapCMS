---
name: launch-journey-mail-line
description: The set-up card's mail line "SPF record found, DKIM record missing, DMARC record needs a look": its four keys of its own and why it does not use "{var:1} found" (#13080)
module: launch_journey
---

## What does the mail step's line say?
- When the mail step's reason is `dns`, `pg_launch_journey_step_line()` names each record by its fact (`mail_spf`, `mail_dkim`, `mail_dmarc`): `ok` "{var:1} record found", `error` "{var:1} record missing", `warning` "{var:1} record needs a look", anything else "{var:1} record not checked". Turkish: "kaydı bulundu", "kaydı eksik", "kaydı gözden geçirilmeli", "kaydı denetlenmedi".

## Why keys of their own?
- Before #13080 the line used "{var:1} found", the search results' key ("{var:1} sonuç bulundu"), so a Turkish panel read "DKIM sonuç bulundu", and "{var:1} needs a look" / "{var:1} not checked" had no Turkish. Found on the first live 2026.11.0 beta site.
- The keys were picked from an array, which `check_lang.php` cannot see; each is now a literal `lang()` call, so the check catches a missing one. Pinned by `test_launch_journey_mail_line_words` in `tests/launch_journey_facts_test.php`.

Related: docs/memory/ui/launch-journey-setup-card.md, docs/memory/core/translation-rules.md
