---
name: approval-guests-wait-send
description: An approval request an application makes to people outside the team is sent when a person of the staff presses Send; the card, the states of an e-mail, the API's fields, the bell (#21615)
---

## When does an application's approval request to people outside the team go by e-mail?
- An approval request an application makes to people outside the team is sent when a person of the staff presses Send. `ws_approval_create()` keeps the e-mails waiting for `app_id > 0` and for a run without a person; a request made in the panel or from a person's own device session is mailed at once.
- Send is the panel action `ws_approval_guests_send` alone (`ws_approval_guests_send()`): it asks `ws_approval_can_ask_guests()` and `ws_can_post_channel()`, and refuses any call of the external API. `ai_parity_claude.php` keeps it left out on purpose.

## How is the state of an e-mail kept?
- No column of its own (`ws_approval_guest_mail_state()`): `sent_at` 0 waits; `sent_at` and `expires_at` set is sent; `sent_at` set and `expires_at` 0 could not be handed over ("Could not be sent", at the first send too: `ws_approval_guest_add()`), and "Send again" on that person's line tries it again; `sent_at` 0 on a request that ended is "Not sent" for good.
- A waiting row holds the hash of a token nobody has, so no link opens it. The token and the link's 30 days start at Send.
- "Send again" is refused on a waiting row.

## What does the card show, and what does the seal do?
- Staff read every address and the e-mail as it will go: `ws_approval_guest_preview_words()` calls `ws_approval_guest_mail_words()`, the one place that builds it, with words for the link and the last day. Others read that the e-mails wait for the staff, without addresses or the button.
- `mails.seal` is a hash of every waiting row and its words. Send refuses another seal ("changed since"), and the card is drawn again.
- Each row is claimed with `WHERE sent_at = 0`, so two presses at once send each e-mail once (tried: five people, five e-mails).

## What happens to waiting people when the team answers?
- "Any one of them": the team's answer settles the request, the waiting people are "Not sent". "All of them": it stays open until they are sent and answer; a refusal or the deadline ends it. Waiting never counts as an answer.
- Closed, decided, expired, message deleted, channel archived: `ws_approval_guests_ended()`, nothing is sent.

## What does the external API say?
- `mails_waiting` on the approval and `mail` (waiting, sent, failed, not_sent) on each guest, in GET, in the 201 and in the dry run; `link_expires_at` is null until sent. The same call again sends nothing.

## Who learns that e-mails wait?
- The person the request is made for, on the `approval_requested` line of the bell: "E-mails wait for your Send", then "The e-mails were sent" or "An e-mail could not be sent" (`mail_waits` of `ws_approval_answers()`: 1 waits, 2 failed). No kind of notice of its own.

## What does it cost?
- A waiting card adds one query (is its message in an earlier version) to a page of messages; one read serves all cards for the messages.
- Tests: `tests/approval_guests_wait_send_test.php`; one of them reads the source for every door that may name a guest (a flow's box, `/approval` and a content proposal cannot).
