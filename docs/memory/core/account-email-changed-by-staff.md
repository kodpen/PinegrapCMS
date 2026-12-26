---
name: account-email-changed-by-staff
description: Edit User gives somebody else's account another e-mail: the save's notice names its other sign-in methods and offers to remove them; nothing goes by itself; the API and the Workspace say the same
module: user_ways_in
---

## What does the save say?
- When somebody else's account gets another e-mail on Edit User and has sign-in methods beside the password, the save's notice names them and offers to remove them; nothing is removed by itself (architect, 2026-12-25). The account's sessions do end ([[old-address-told]]).
- Named by kind and number: each provider's name, how many passkeys, two-step sign-in. Never the connected account's own address.
- Nothing for one's own account, for an address that differs only in letter case or spaces (`pg_email_given()`), or for an account with a password alone.
- It stands on the screen the save lands on: the users list, or Edit Contact after Create Contact.

## What does "Remove the old ways in" do?
- A POST to `edit_user.php` (`pg_remove_ways_in`) with the CSRF token: `pg_user_ways_in_press()` checks the rights, removes the providers, the passkeys, the second step and every session through `pg_signin_ways_in_remove()`, and writes who pressed it to the activity log.
- The rights are those of the buttons in the "Sign-in and Sessions" drawer (`pg_user_ways_in_refusal()`): an administrator any account, others only one below their own role. Without them the notice has no button.
- An account without a password has no button either, as "Disconnect" refuses the last way in: the notice says that it needs a password first.

## Which other ways change an account's address?
- `POST /users/{id}` answers the same sentence in `warning` and removes nothing.
- An assistant's key holds no `users:write`. The Workspace's change of a user's e-mail (a proposed change a person applies, a scheduled change or a flow) says the same sentence and removes nothing.
- No other Workspace door writes an account: the record drawer and a bulk change take no account, and an account's change has no Undo.

## Where does the Workspace say it?
- On the change's card, to whoever may change the account: before Apply ("The account ada keeps its other ways in when its e-mail address changes: Google, 2 passkeys.") and after it, as long as the account has that address. The card carries a link to Edit User, where "Sign-in and Sessions" has the buttons, and no button of its own: the cards have none that acts on the account.
- In `warnings` of the answer to who applied it (a task's card shows them, `POST /workspace/changes/{id}/apply` answers them).
- In a decision only in the person's own talk with an assistant, which is what the assistant reads back. Every member reads a channel's decision, so there it is left out.
- A scheduled change: the Site Log, the run's line of a flow without a channel, and the person's own talk.

## Where is it built?
- `includes/fn/user_ways_in.php`, loaded with `require_once`; the Workspace's part is `includes/workspace/user_ways_in_line.php`. Tests: `tests/user_ways_in_test.php`, `tests/workspace_user_ways_in_test.php`.
- A liveform message with a form in it: the form ends the message's paragraph, so `.alert p.warning:has(+ form)` in `backend.src.css` takes the line between them away.

Related: docs/memory/core/account-email-proven-reset-link.md, docs/memory/core/email-address-moved.md, docs/memory/api/api-users-write.md
