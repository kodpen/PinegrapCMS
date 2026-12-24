---
name: comment-mail-disabled-account
description: Why does a disabled account get no e-mail about a new comment: the followers' and the record submitter's mail go to enabled accounts only, an address without an account keeps its mail
module: comments
---

## Who gets the mail about a new comment when an account is disabled?
- A follower or a record's submitter whose account is disabled ([[user-disabled]]) gets none, on a public page too. The moderators' mail follows the same rule ([[comment-notice-enabled-accounts]]).
- The follow (`watchers` row) and the record stay: the mails start again when "Account enabled" is switched on.
- An address without an account keeps its mail. An address that is the e-mail of an account counts as that account, also when it was typed as a follower or in the form's e-mail field; when several accounts carry it, one enabled account is enough.
- The address decides, not `forms.user_id`: a form a member of staff typed in for a customer carries the staff member's id, and disabling that account must not silence the customer.
