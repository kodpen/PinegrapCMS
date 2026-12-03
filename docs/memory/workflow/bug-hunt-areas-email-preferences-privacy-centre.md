---
name: bug-hunt-areas-email-preferences-privacy-centre
description: Bug hunt of the e-mail preferences address proof (EP1) and the Privacy centre's first-use steps PC1-PC5 (2026-12-03): two faults fixed, one issue, what read clean
module: privacy_export
---

## Which area was it?
- EP1 (#12984): `includes/fn/email_address_proof.php`, `confirm_email_address.php`, the not-signed-in branch of `email_preferences.php`, the `epo`/`epn` limits.
- PC1-PC5 (#12913, #12943, #12955, #12973): the retention rules shown (`pg_privacy_rule_shown()`, `pg_privacy_rules_present()`), the export's Privacy requests section, the erase and export screens' sections, the Answer tab, the hold of an open request (`pg_privacy_erase_open_requests()`), the passive contacts skip.

## What was fixed?
- The export's role rule looked only at the accounts tied to the person: a manager could export a contact that carries an administrator's address, with that address's orders, mail and requests. Now `pg_privacy_export_check_users()` adds the accounts holding the person's addresses, as the erasure does (`core/personal-data-export-role.md`).
- The bell's privacy request lines named "Privacy centre › Requests"; the segment is "Data requests" (`core/privacy-request-words.md`).

## What became an issue?
- #13111: an erasure answered after an information answer deletes the export file the person was just sent (the hold makes staff answer the information request first); two open erasure requests hold each other. A product question.

## What was read and found clean?
- The confirmation link: signed over both addresses and the time under its own purpose; used twice is "done"; run out after 7 days; another address fails the signature; a changed case or spaces keeps it. A GET writes nothing; the POST checks the form token and the signature again; "taken" changes nothing.
- Before confirmation: the save writes the lists and the opt-in under the old address, consent rows included; the form shows the old address; one sentence whether or not a mail went.
- The hold: open and proven requests only, the request answered let through, released once it is answered or refused; unproven rows deleted with the person; the passive contacts rule skips such a person.
- The export's requests: proven rows only, by address, contact or account; staff's own columns not read.
- PC1: a bound rule hidden only while off; the save of a hidden rule keeps it off.

## What is left?
- A member's contact moved by the confirmation keeps the account's own `user_email` (the visitor branch never touched `user`, before EP1 either).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/email-preferences-address-proof.md, docs/memory/core/privacy-request-holds-erasure.md
