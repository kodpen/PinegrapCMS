---
name: erp-accountant-screen-steps
description: Steps AC1-AC5 of the plan erp-accountant-screen (claim as [plan:erp-accountant-screen] <step>): the frame and Summary, the two document tabs, the invitation, the landing, the close-out
---

## Which steps?
Each waits for the one before it: they share `erp_accountant.php`. The screen's description is in `erp-accountant-screen.md`; a screen step opens the screen on a sandbox, as an owner and as a read-only accountant.

- AC1 (M) The frame and Summary. Screen step. The menu and title read "Accountant"; the period moves into the head with "Build the pack"; the tabs; today's Packs card becomes the Packs tab and the other three cards the Settings rows. Summary is drawn from a pure function over `erp_accountant_collect()`'s summary (`includes/erp/accountant.php`), tested; the till sheets' rule (`with_cash`) is kept as it is.

- AC2 (M) The Sales and Purchases tabs. Screen step. The period's documents on the list table driver, from `erp_accountant_documents()`, so the rows are the pack's rows; the gate stays `validate_erp_access($user, 'accountant')`.

- AC3 (M) The accountant row. Screen step. An invitation creates a role 3 user with `manage_erp` and `manage_erp_readonly` and sends the set password link by the path Add User uses; whoever may add users and change ERP settings may send it. An address a user already has is refused with a link to that user. "Send the invitation again" makes a new link. "Remove access" clears the two rights. The three are written to the Site Log. The checks are pure functions in `includes/fn/`, tested.

- AC4 (S) The landing. A user whose only panel right is the read-only one arrives on the Accountant screen after the sign-in, and the invitation's and the monthly pack's e-mails lead there. First find what decides a user's first screen today and keep it for everybody else.

- AC5 (S) Close-out. `erp/erp-accountant-pack.md` and `erp/erp-readonly-accountant-right.md` say what the screen is now, `erp/erp-file-map-features.md` names it, the screen's rules go into a file of their own under `erp/`. The PR body names the line `[NEW] Added the accountant's screen: the period's figures and documents, the packs, and an invitation for the accountant`. This plan's two files are deleted.

## What is each step's own call?
- Names, the split of the file, the tests. A question of product behaviour (what an accountant may see beyond today's right, a new e-mail's words on a designed page) goes to the architect (`workflow/architect-asking.md`).

Related: docs/memory/plans/erp-accountant-screen.md
