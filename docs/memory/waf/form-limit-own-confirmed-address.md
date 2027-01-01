---
name: form-limit-own-confirmed-address
description: A signed-in person who sends a form with the confirmed address of their own account is not held by the address's limit for the day, nor counted by it: who counts as that, what stays, where it is asked
module: custom_form
---

## A parent sends one form for five children: is the fourth held?
- No, when the address the form writes to is the confirmed address of the account they are signed in with. Each record gets its contact, its e-mail, its group and its flows as the first one does.
- Before (#24143): the day's limit of an address (`cfr`, 3 a day) counted whoever typed it, so the fourth and fifth were stored with no contact and the parent got no e-mail.

## Who is counted as before?
- An account that has not confirmed its address (registration alone does not), a visitor not signed in, and anybody who types another address. Over the limit the submission is held with the same thank-you (`form-limit-mail-held.md`), so a stranger does not learn whether the address is on file.
- The visitor address's limit for the hour (`cfi`) and the domain's (`cfd`) count everybody.

## Where is it decided?
- `pg_cf_throttle_limits_for($email, $user_id)` (`includes/fn/custom_form.php`): the day's limit is 0 for such a sender, so `pg_cf_throttle_subjects()` draws no `cfr` row: it holds nothing and adds nothing to the address's count. `custom_form.php` and the finish of a saved form (`pg_form_finish_check()`) both ask it.
- The proof is `pg_email_address_proven_by()`: letter case, spaces around and the two spellings of one domain (letters or `xn--`) aside, the address is the account's letter for letter. `name+tag@` and other dots at Gmail are another address here, though the counter folds them to one inbox.
- An account older than the confirmation column counts as confirmed, as everywhere on the site.

## Why is it safe?
- The mails go to the person who sends them, and the hour's limit still stands.

Related: docs/memory/waf/form-limit-mail-held.md, docs/memory/waf/form-submission-limits.md
