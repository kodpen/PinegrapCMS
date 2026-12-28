---
name: sign-up-link-page
description: The page behind a sign-up's e-mailed link (confirm_sign_up.php) - what it shows, what stands there at the button counts, which consent_log rows it writes (signup_link)
module: email_confirmation
---

## What does the link's page do?
- `confirm_sign_up.php`: a visit changes nothing; its POST spends the token, opens the account with the address proven, signs in and goes on as the form would have (`pg_sign_up_done()`).
- It shows what was entered, to be corrected: the names, a typed username, each consent question with its answer in the form's own words (kept in `data.questions`; a site's own PHP layout: the site's sentence), and the mobile number beside an SMS question. What stands there at the button counts (`pg_sign_up_stands()`).
- The other contact fields the form filled are not shown; another name or number leaves them out.
- A username nobody typed is settled there: one made from the address is used when it is free, else the page asks. A typed one is checked at the button.
- Something changed there is said in the label of the contact's audit line, without the values. A link that is used, over 24 hours old, replaced, or whose address got an account since reads one sentence.
- "This was not me" ends the request.

## How are the consents recorded?
- The link proves the address, so nothing waits for a later proof ([[email-answers-unproven]]): `pg_sign_up_answers()` writes the e-mail answer to every contact of the address, over an earlier refusal too. A question the form did not ask changes no other contact.
- `pg_sign_up_consents()`: a yes left standing is a `pending` row on the day it was entered and a `granted` row on the day of the link; a no left standing is one row of its own day. Rows of the first day carry no account, which was not there yet: a sign-up's no that names one is applied at the next proof.
- A no that stands against a yes given since the form was sent is of the link's day, `signup_link`. What staff press while signed in as a customer is `panel`.
- An answer changed there is one row of the link's day, source `signup_link`. A yes to SMS counts for the number entered with it: for another number it is of the link's day, without a number there is none.
- Any yes to e-mail standing at the button lifts a bounce or complaint block, also where the log said yes already. The notice's consent has no refusal row, as everywhere.

Tests: `tests/sign_up_same_answer_test.php`. Related: docs/memory/core/sign-up-by-link.md, docs/memory/core/consent-log-writers.md
