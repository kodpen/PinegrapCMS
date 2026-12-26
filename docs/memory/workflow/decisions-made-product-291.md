---
name: decisions-made-product-291
description: Decisions made, product part 291 (2026-12-23, architect): an account number is never given again, a deleted account's flows and scheduled messages, form access by e-mail match needs a proven address
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-290.md`.

## Is a deleted account's number ever given to a new account? (architect, 2026-12-23, #18332)
- Architect (2026-12-23): no. The highest number ever given is kept, and a new account always gets a higher one, whatever the database server would hand out after a restart (the precedent: `designer/page-revisions-reused-id.md`).
- The highest number lives in `config_text` (`data/config-table-no-varchar.md`), not in a `config` column. Every place that creates an account goes through one door, which takes the number under a lock and inserts it explicitly; nothing changes the table's counter at run time.
- An upgrade step seeds the number from `user` and from the tables that still name an account. A test proves the pure rule, red first, and a guard test refuses a second `INSERT INTO user` outside the door.
- The PR and its memory file state this rule only.

## What do a deleted account's flows and scheduled messages do? (architect, 2026-12-23)
- Before: a deleted person's scheduled message was not sent and their flow did not start, and nobody was told (`workspace/flow-disabled-owner-hunt.md`, `workspace/scheduled-disabled-creator.md`).
- Architect (2026-12-23): at the deletion (`pg_user_delete()`) the person's live flows leave "live" by the state a flow switched off by hand already has; they are handed to nobody by themselves (a Manager may take one over: `decisions-made-product-297.md`), and the flows list says the owner's account was deleted. No new state.
- Their waiting scheduled messages and actions are cancelled at the deletion, not left to fail later.
- The Workspace's managers (Manager and above, `decisions-made-product-297.md`) get one notification: who was deleted, how many flows stopped, how many messages were cancelled. The person deleting reads the same sentence.
- An upgrade step does it once for flows whose owner is already gone. A disabled account is not changed by this.
- A worker who finds the existing state cannot carry it comes back to the architect; no column is added for it.

## When does an e-mail address open a submitted form to a member? (architect, 2026-12-23, #18277)
- Follows two owner decisions: a guest order joins only an account whose address is proven (`decisions-made-product-232.md`), and accounts that existed at the upgrade count as proven (`decisions-made-schema-68.md`, `core/account-email-proven.md`).
- Architect (2026-12-23): an address match gives a submission's rights only while `user.user_email_verified_at` is above 0. It holds for the submitter's address and for a watcher added by address; a watcher added by user id and the person who submitted while signed in are unchanged.
- Every reader of `core/submitter-email-access.md` asks it: the form item view and its edit post, the watcher handler, the comment attachments of `get_file.php`, posting a comment, the list view, its feed and the designed list.
- One measure, in `includes/authentication.php` beside `pg_email_address_matches()`, because `get_file.php` loads no `includes/fn/`. Without the column (upgrade not run) the readers behave as before.
- Who stays shut out: an account opened after the upgrade that never proved its address, and one that changed it. A member has no screen to prove an address by themselves yet (`architect-open-items-2.md`).

Related: docs/memory/core/user-write.md, docs/memory/core/submitter-email-access.md, docs/memory/core/account-email-proven.md, docs/memory/workflow/decisions-made-product-232.md
