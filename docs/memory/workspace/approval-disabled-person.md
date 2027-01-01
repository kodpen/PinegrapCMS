---
name: approval-disabled-person
description: A disabled person is not asked to approve (ws_approval_eligible()), what a flow's approval box does with one, and who moves on a request that already waits for them
---

## Who is refused?
- `ws_approval_eligible()` leaves out `ws_disabled_ids()`: a disabled account keeps its membership and rights, so both alone let it through (#18317). Every door asks it: the form, `/approval`, the API and its dry run, a flow's Publish, a board rule, a waiting content change (its designers).
- By hand, over the API and at Publish the request is refused: "Only people in the channel who may write in it can be asked to approve."

## What of a flow or action made before they were disabled?
- A published flow's approval box checks its people again at each run. With "Any one of them" the disabled and the deleted ones are left out and the others are asked (`ws_step_approvers_gone()`, `ws_step_approvers_left()`, in `ws_step_run()` and Try); with "All of them", or with nobody left, the box fails with the refusal above and leaves on its failed arrow.
- A person who left the channel but still has an account fails the box, as before.
- A scheduled action drops whoever may not be asked, under both rules (`ws_approval_create()` with `$strict` false), as it did for somebody who left the channel.

## A request that already waits for somebody disabled later?
- It stays open. When nobody else can approve it, its channel and its asker are told (`gone-person-work.md`); the asker takes it back, or staff (role 2 or above) close it, and it is asked again of somebody else. Nobody answers in the gone person's place.

## An approval given before its giver left or was disabled?
- Architect (2026-12-31): it still counts, on an ordinary request and on an assistant box ("Everyone approves", "Apply none").
- The last approver's right is asked as they press, the right to write as it is written. When the person the flow runs for is gone, nothing is written.
- A refusal sets the row aside, whatever approvals it had.
- When a chosen person left without approving, "Everyone approves" cannot be completed (`ws_assist_approvals_need()` counts the people saved in the box). When the time ends, the box's "When the time ends" works: Close sets the change aside as "Closed unanswered.", Apply writes it without the missing approval where the area is at "Applies" (confirmed 1, 2026-12-31).

Tests: `tests/workspace_disabled_person_test.php`.
