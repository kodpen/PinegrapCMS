---
name: prototype-approval-hunt
description: Bug hunt of prototype approval (2026-12-18): the hold read past a forged publish_from_draft, the design's verdict read keeping the newest; what read clean and what was left
module: prototype_verdicts
---

## What was fixed?
- A page save read only the hold of `publish_from_draft` when one was named, so an editor save of a held draft going live with `publish_from_draft` set to any other page put it on the site past "Publish only after approval". The save now reads both (`pg_proto_approval_hold_ids()`): the saved draft going live and the named draft.
- `pg_proto_verdicts_of_style()` read the oldest 5000 verdicts of a design, so past 5000 the designer's Comments list and the status marks lost the verdicts that stand. It now reads the newest 5000 (`pg_proto_verdicts_of_style_sql()`) and hands them oldest first.
- Tests: `tests/prototype_approval_hold_test.php` (`test_prototype_approval_hold_ids_read_the_saved_draft_and_the_named_one`), `tests/prototype_verdicts_test.php` (`test_prototype_verdicts_of_style_read_the_newest`).

## What read clean?
- The verdict door (`prototype_comment.php`): one `link` answer for revoked, expired, gone and unknown links, so a token never tells whether a link exists; same origin and the session token before anything; the session must have opened the link; a team link needs a signed-in role that may view.
- `pg_proto_verdict_check()` and `pg_proto_verdict_seen_ok()` on arrays, empty and odd values (no PHP 8 warning); a repeat writes nothing; a failed insert answers 500 `save` and nobody hears of it.
- `pg_proto_link_plan_approval()` from the dialog and the API: arrays, a bad address, a date past the expiry; the address never reaches the lists, the API's link, the viewer or an event.
- The receipt and the review mails are plain text with values from checked fields; the designer's verdict chips and Request changes notes are escaped (`esc()`); the viewer draws them with `textContent`.
- Every writer of a draft going live in `prototype_approval_hold_test.php`'s list; a content proposal's fields are a fixed key list, so a proposer cannot send `approval_override` or `publish_from_draft`.

## What was left?
- Revoking a link, or its expiry, releases its hold (`pg_proto_approval_hold_pick()` skips such links, as the plan built it): a designer can revoke and publish without role 0's "Publish anyway". Changing it is a behaviour question for the architect.
- The hold reads the stored draft: a draft changed and published in the same save is not caught (`prototype-approval-hold.md`).
- The Comments list's stamp is the sum of the newest comment id and the newest verdict id: a deleted newest comment and a new verdict could cancel out and the list is not fetched until the next change.

Related: docs/memory/designer/prototype-approval-hold.md, docs/memory/designer/prototype-approval-store.md, docs/memory/designer/prototype-approval-review.md
