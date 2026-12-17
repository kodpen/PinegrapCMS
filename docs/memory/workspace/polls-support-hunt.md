---
name: polls-support-hunt
description: Bug hunt of polls in messages and support requests (2026-12-17): the guest page's poll box, taking a poll back in a race; what read clean
---

## What did the guest page get wrong about polls?
- `ws_guest_messages()` sent a poll without `withdrawn`, without `closes_at` and without the "Other" row's mark, and `drawPoll()` in `assets/js/workspace_guest.js` drew every one of them votable.
- A poll taken back, or past its closing time before anything closed it, showed live choices; a click got "The poll was taken back." or "The poll is closed.".
- A guest who chose the "Other" row could never vote: the page had no words field and `ws_guest_vote()` refuses that row without `other_text`.

## What does the guest page do now?
- Pure `ws_guest_poll_view($poll, $agent, $now)` builds the guest's poll: `readonly` for an agent's poll or one taken back, `closed` also past `closes_at`, `withdrawn`, and each option's `other` and `my_text`. Voters by name only, as before.
- `drawPoll()`: a taken-back poll shows "The asker took this poll back." in its foot. Ticking "Other" opens "Write your own answer" with Send (Enter sends too); the vote goes with `other_text`. Any other row votes at once, as before.
- Tests: `tests/workspace_guest_poll_view_test.php`.

## What was wrong with taking a poll back?
- `ws_poll_withdraw()` answered ok whatever `ws_poll_withdraw_write()` did. That write takes only a poll still open, so an agent question answered (or a poll closed) between the check and the write was reported taken back while it stayed answered.
- Now a write that changed nothing answers "The poll is closed." (field `closes_at`), in the panel and `POST /workspace/polls/{id}/withdraw`. Test: `tests/workspace_poll_again_test.php`.

## What read clean?
- Polls: `ws_poll_vote()` and its check (taken back, closed, past its time, earlier version, deleted question, who may post, who an agent question asks), the first-answer settle, `ws_poll_close()` and autoclose, the change's rules for voted options, the API vote and close, the guest vote's gates (CSRF, read-only link, archived room, agent polls), anonymous polls hiding voters and words, the open-items list.
- Support requests: the signed page (token, box, visible mails, reply mail and its tag, throttle, 404 card), My Account rows, the chat door (who may, subject tags, duplicate Message-ID) and the form door.

## What was left?
- `ws_poll_vote()` reads the poll before it writes; a person's vote landing in the instant a close runs can still be stored after `closed_at`. Not changed: the window is one request wide and no user report shows it.
- `ws_can_close_poll()` lets `created_by` close an application's poll from the panel; whether an application's owner may close it is not written in memory and was left as it is.
