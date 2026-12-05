---
name: mail-phone-archived-channel
description: The WhatsApp and SMS cards' Channel field when the kept channel was archived: drawn by its name, marked, with a note (#13630)
---

## What does the Channel field show for a kept channel that was archived?
- Communication › WhatsApp (step "Conversations") and the SMS card: a kept channel that was archived, open or private and read by the person, is drawn as "# name (archived)", chosen, the field marked `is-invalid` and tied by `aria-describedby` to the note "This channel is archived: messages are not brought into the Workspace until another channel is chosen."
- Code: `ws_mail_phone_card_field()` loads the kept channel (`ws_channel()`), `ws_mail_phone_archived_shown($channel, ws_can_read_channel())` decides, and `ws_mail_phone_channel_html(..., $archived)` draws it.

## Why?
- `ws_mail_box_channels()` lists only channels not archived, so the kept one read "A channel you do not see" even to the person who archived it, and saving kept it. `ws_mail_phone_ingest()` then refuses every message with `no_channel`; only the bell notice and the contact's history got the WhatsApp message, and no screen said so (#13630).

## What stays as it was?
- A kept channel hidden from the person (not read, or not an open or private channel) still reads "A channel you do not see", unmarked; saving keeps it (`ws_mail_phone_channel_decide()`).
- Saving the card with "No channel" or another channel clears the mark on the next draw; drawing the card saves nothing.

## How is it tested?
- `tests/workspace_mail_phone_test.php`, `test_workspace_mail_phone_channel_archived()`.

Related: docs/memory/workspace/mail-phone-conversations.md
