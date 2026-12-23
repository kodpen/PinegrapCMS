---
name: mailchimp-opt-out-moved-address
description: MailChimp sync's opt-out step also sends the addresses an opted-out person moved off on the site (#18246): which moves are followed, which former address is left alone
module: mailchimp_opt_out
---

## Does an unsubscribe reach the address a person had before?
- Yes. `mailchimp_sync_opt_outs()` (`mailchimp.php`) adds the former addresses of opted-out contacts to the opted-out addresses, then treats them alike: the same record, batch, GET and PATCH (`mailchimp-site-opt-out.md`).
- Before, only the address a contact has now was sent. After a change on E-mail Preferences the audience still held the old one, so MailChimp campaigns went on to the old mailbox after an unsubscribe.

## Where do the former addresses come from?
- `audit_log`: the contact update lines with source `site` that hold an `email_address` (`pg_mailchimp_moved_query()`), read by `pg_email_moved_from_in()` (`includes/fn/email_address_moved.php`), the reader the one-click unsubscribe uses.
- Moves staff, the API or an import made are not followed: the address corrected may have been a stranger's.
- Several moves in a row give each address left on the way. A line the audit trail's retention removed is no longer known.

## Which former address is left alone?
- One a contact has today: that contact's own opt-in decides, by the step's first query.
- One the account of another person has today. The mover's own account is no other person (`user.user_contact`).
- One a contact moved off whose address now is not opted out: when two people shared a mailbox, both must have opted out (`pg_mailchimp_opt_out_moved()`).

## Is the member's address changed in MailChimp?
- No. Whether the audience's member should follow the person to the new address is a product question; the step only sets a member to unsubscribed and never adds one.

Tests: `tests/mailchimp_opt_out_moved_test.php`. Not seen with a MailChimp account.

Related: docs/memory/api/mailchimp-site-opt-out.md
