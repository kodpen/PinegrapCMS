---
name: conversation-of-gone-holder
description: A Workspace conversation still held by a disabled person or one out of the team goes back to nobody when the customer writes again or it is opened by hand; the channel line
---

## What happens when the customer writes again?
- `ws_mail_ingest()` and `ws_mail_phone_ingest()` call `ws_gone_mail_take_back()` (`gone_work.php`) before the holder is told: a holder who is not in the team now (`ws_user_in_team_now()`: disabled, "Not in the team", role taken, deleted) is taken off, whatever the status was. Nobody gets `mail_customer`, and no away text goes in their name.
- The mail itself is unread for the whole channel, as a new conversation's is; there is no notification of its own, as there is none for a new conversation.
- Before (#18271), a conversation closed when they left (`ws_gone_mail_release()` leaves the name on closed ones) opened in their name and only they were told.

## Which line says why?
- In the channel, under the mail: "{name} is no longer on the team, so nobody holds this conversation now: {subject}" (a deleted account: "Whoever held this conversation …"). `ws_gone_mail_line()`, pure; the subject is the sender's text, so `<` and `>` are stripped and no tag in it is live. A phone conversation has no subject: the customer's name or number.
- No line in a mailbox's own room (it draws no system lines) or for a plain box, which shows no holder.
- The UPDATE names the holder it takes off: two mails at once write one line, and somebody who took it meanwhile keeps it.

## Opened again by hand?
- `ws_mail_conversation_check()`: a closed conversation set to Open or Waiting without a new holder also loses a gone one (`ws_mail_reopen_asks_holder()`, pure), no line. The API's dry run answers the same.
- Closing, or any change of one that stays closed, keeps the name of whoever answered it.

## Do the box's mail rules run again?
- No. They are for a new conversation; a rule that closes would close the customer's answer.

Tests: `tests/workspace_disabled_person_test.php`.
