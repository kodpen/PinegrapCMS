---
name: mail-refused-recipient
description: A Workspace e-mail to several people that one of them did not get: the line under the card's state, who sees a Bcc address, the one notice, later tries, where it is kept, the API's not_delivered
module: mail, mail_queue
---

## What does a mail read when one of its addresses was refused?
- PR #23964 (2026.11.0, #23920). Before, the card read "Sent by e-mail" and only the Site Log named who did not get it.
- The state stays one word. Under it stands one line, "Not delivered to {address} ({reason})." (`ws_mail_missed_line_html()`, `.ws-card-warn`), on the channel's card, the forwarded mail's line and the reading pane.
- The reason is the server's answer cut to `WS_MAIL_MISSED_REASON` (200) characters and escaped; the whole of it stays in the Site Log.
- Everybody refused, or every To refused while a Cc has it: the state is "Not sent" with Send again, as before.

## Who sees it?
- Everybody who reads the conversation. An address in Bcc is named to the writer alone (`ws_mail_missed_seen()`, the item's `user_id` against `reader_id`); when only a Bcc missed the mail the others see no line. The reason of a failed mail leaves a Bcc address out for them too (`ws_mail_missed_reason_shown()`).
- One function each: `ws_mail_missed_is_writer($item, $reader_id)` says who the writer is, `ws_mail_missed_line_text($item, $reader_id)` gives the line's text, not escaped.
- A reader whose answer other people read counts as somebody else (`ws_api_mail_read_by()`, `ws_viewer_answers_others()`, `ws_viewer_with()`).

## Who is told, and how often?
- The item's `user_id`, once for each e-mail, by the inbox kind `mail_unsent`: "Your e-mail in {channel} did not reach everyone". A second address that is given up later joins the line and tells nobody again.
- The managers' bell (`mail_failed`) is as it was.

## And an address refused for now (4xx)?
- Silent while the queue's row for the rest tries again; when the last try fails, or the row is given up or deleted, the same line and notice. With no job running there is no later try: told at once.
- The row for the rest has no `on_outcome` (its end is not the mail's end) but keeps `on_missed` and `missed_ref`: `core/mail-queue-outcome.md`. An address that gets the mail at a later try leaves the line.

## Where is it kept?
- `ws_mail_items.send_error` of a `sent` mail, as `{"missed":[["t1","550 …"]]}`: the place in To (`t`), Cc (`c`) or Bcc (`b`), never the address itself, so an erased or exported address is found in the lists alone. `ws_mail_missed_kept()` reads it, `ws_mail_missed_text()` writes it within 500 characters: reasons are shortened before a place is dropped.
- An empty `missed` list means the writer was told and everybody has the mail since. A `failed` mail's `send_error` is plain text as before.

## The API?
- `WorkspaceMail.not_delivered`: a list of `address` and `reason`, by the same rule for a Bcc. A field added.
- `bcc` is given to the writer alone, else null; `send_error` of a failed mail is the card's own text for that reader (`ws_mail_missed_reason_shown()`). A flow's or an assistant's mail has the job's owner as its writer. The API gives a reader no more than the card does.
- Send again names a blocked Bcc address to the writer alone.

## What do orders, forms and campaigns do?
- What they did: only a row that names `on_missed` is told of (`pg_mail_missed_given_up()`).

Tests: `tests/workspace_mail_missed_test.php`. Tried on a sandbox with a stand-in SMTP server that answers 550 and 451 (`platform/every-mail-sent-hunt.md`). Related: [[mail-send-outcome]], docs/memory/core/mail-one-bad-recipient.md
