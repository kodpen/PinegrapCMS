---
name: user-disabled-notice
description: What the notice says once "Account enabled" is switched off on Edit User - what stops, bookings ahead, where the address is still a recipient - and the recipients in the Delete question (#19032)
module: user_left_behind
---

## What does the save say once an account is switched off?
- One notice, "The user has been saved.", goes on with `pg_user_disabled_text()`: what stops while the account is off and the bookings ahead (the sentences of the question before it, `pg_user_disabled_sentences()`), then where its address is still a recipient of the site's e-mails (`pg_mail_recipients_left()`, `includes/fn/mail_recipients.php`), each place once with its count.
- Create Contact on the same form saves too: the notice and the save's warnings stand on the contact it opens (#20020; before, it said nothing).
- Only the save that switched it off says it; an account that was off already, or one that leaves nothing, gets the plain notice.
- A new sentence about a disabled account goes into `pg_user_disabled_sentences()`, so the question and the notice stay one text.
- Before, the site's e-mails went on to the address of a person who had left and no screen said so.

## Does the Delete question name the recipients?
- Yes, on Edit User, after what is left behind, as the notice after the users list's Delete Selected does.

## And elsewhere?
- The users list has no switch that disables. The Site API's and the MCP's `disabled` field answers with the account alone: their delete has no field for what is left behind either (`running_subscriptions` lists subscriptions).

## Tests?
- `tests/user_left_behind_test.php`.

Related: docs/memory/core/user-delete-question.md, docs/memory/core/user-disabled.md, docs/memory/workspace/gone-person-work.md
