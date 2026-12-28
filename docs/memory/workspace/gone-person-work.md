---
name: gone-person-work
description: Bug hunt of a person who leaves the team (2026-12-22): what is let go or said when an account is deleted, disabled or out of the team, and the check a disabled account needs beside its rights
---

## Which check does a disabled account need?
- `ws_rights()` / `ws_viewer()` read the role and "Not in the team" only, so `member` stays true for a disabled account, and it stays in its channels. Code that acts for, or waits for, somebody who is not the reader also asks `ws_disabled_ids($ids)` (people.php), `pg_user_id_is_disabled($id)` or `ws_team_ids()`.

## What happens to work that waits for them?
- `includes/workspace/gone_work.php`, called by `ws_channels_user_deleted()` and `ws_channels_user_left_team()` (channel_gone.php), so from every door these have (`channel-gone-person.md`).
- E-mail conversations they hold go back to nobody (`ws_gone_mail_release()`): open and waiting ones; of a deleted account the closed ones too. Before, the customer's next mail notified only the person who had left.
- A conversation still in their name (closed when they left, or held since before this rule) goes back to nobody when its customer writes again: `conversation-of-gone-holder.md`.
- An open approval request only they could still settle (rule "all", or nobody of the team, customer or agent still to answer: `ws_gone_approval_stuck()`, pure) gets a line in its channel, and its asker the inbox kind `approval_answered` with the gone person as actor, which reads "Somebody you asked to approve is no longer on the team". The request stays open; asker or staff take it back. No vote is dropped.
- Their running task timer stops (`ws_gone_timer_stop()`), and a task or plan item keeps naming them until a save takes them off: `employee-leaves-hunt.md`.

## What else was fixed?
- A check-in does not wait for one (`ws_status_cards_map()`), a direct message with one is read only (`ws_direct_reachable()`), and their Send later mail is held as a draft (`mail-send-later.md`).
- A walk-in desk left open or paused by a deleted or disabled account reads Closed, can be opened by the next staff member and removed (`pg_waiting_desk_left()`, `pg_waiting_desk_release_left()`); a number still at it stays for whoever opens it, and holds the removal.
- Edit User's Delete question and the Users list's notice after Delete name what is left behind (`includes/fn/user_left_behind.php`): bookings ahead, customer visits ahead, open tasks, application keys, tables nobody else opens; the question also the running flows and scheduled messages, which the deletion closes (`gone-person-flows.md`).
- They say too how many notes nobody else opens are deleted for good (`core/account-own-workspace-rows.md`). What the person still has with the shop, and the question before disabling: `core/user-delete-question.md`.
- A customer visit ahead stays on the Work Calendar without the person who left; staff give it to somebody else (#20246).

## What read clean?
- Flows, scheduled messages, repeating tasks, the calendar address and its sync, connected accounts, shared mailboxes (site accounts, not a person's), prototype links (they stay open: owner), push, API keys of a disabled owner, booking staff, reviewers of applications, mail rules and the away stand-in.

## What was left?
- Issues: the site chat's operator, a repository line written in a disabled person's name.
- A disabled person is not asked to approve: `approval-disabled-person.md`.
- Accounts gone before this change keep what they held until its customer writes again: no upgrade pass.

Tests: `tests/workspace_gone_work_test.php`, `user_left_behind_test.php`, `walk_in_queue_places_test.php`, `workspace_status_test.php`, `workspace_direct_test.php`, `workspace_mail_later_test.php`.
