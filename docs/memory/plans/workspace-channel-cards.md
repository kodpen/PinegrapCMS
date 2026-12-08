---
name: workspace-channel-cards
description: Plan (owner 2026-12-08): a channel's e-mail, poll, approval request and task cards are built as the chosen drawing shows them; one step, WC1, opened on a sandbox at 360, 320 and 1920 px
priority: 6
---

## What is asked?
- Owner (2026-12-08, `workflow/decisions-made-workspace-65.md`): the cards in a channel's conversation looked dated, the warning stuck to the e-mail card and the e-mail read as a form. He chose the third drawing.
- The drawing: `workspace/workspace-channel-cards-drawing/cards.html`, boards 2 and 3; its words: `workspace/workspace-channel-cards-drawing.md`.

## Which rule holds after it?
- The four cards share one shell, head and foot; the screen equals board 2 in both themes. Every fill, line and size is the token board 3 names: no value of the step's own.
- No action, status, right or request changes: only where a control stands and how it looks.

## Which steps?
- WC1 (M) the four cards and the checklist line. One screen, so one worker and one PR.

## WC1: what does it do?
- `assets/css/backend.src.css`: the shell, head, tile, quiet line, warning line and foot as shared classes with real names; the rules of `cards.css` move in, the cards' old frames, side bars and kind lines go. The `.min.css` is never committed.
- `assets/js/workspace_mail.js` (with `includes/workspace/mail.php` where the server prints the card): head with tile, subject and sender; the warning line inside the card and no badge in the message's head; the foot of board 2.
- The status pill: a `pg-pill` button that opens the look's menu with the statuses, then "Assigned to" and the people. It calls what the two select boxes call today; they are removed.
- The pill's keyboard: Enter and Space open it, the arrows move, Escape closes and returns the focus; its `aria-label` names status and assignee.
- `assets/js/workspace.js` (the poll box `pollNode()`, the checklist), `assets/js/workspace_approvals.js`, the task card (`includes/workspace/tasks.php` and its script): heads, options, pills and feet of board 2. The workspace scripts are bundle sources: the `.min.js` is never committed.
- States the pictures do not show keep today's parts inside the new shell: a closed poll and its result, a decided approval, a done task, an answered e-mail (`workspace/mail-card-answered.md`).
- Every button keeps its full name in `aria-label` and `title` where the foot shows a short word ("Open" for "Open the e-mail").
- Texts through `lang()` and `tools/tr_add.php`; no new text where today's label serves.
- Tests: the pure parts red first (which foot buttons a card gets by state, the pill's label). Run the tests of mail, polls, approvals and tasks.
- Sandbox: a channel with three e-mails (one from an unverified sender), a checklist, a poll, an approval request and a task; 360, 320 and 1920 px, light and dark, held against board 2.
- Then on it: change status and assignee from the pill, vote, close the poll, approve, start and finish the task. The wide screen was not drawn: what breaks there is fixed in this step and named in the PR.
- Memory: `workspace/mail-card.md`, `mail-card-answered.md` and `poll-box.md` corrected where they tell the old parts; the drawing's memory file gets the real class names.

## What does WC1 not do?
- The file, voice, form, page and change cards; the Tasks tab and the Board; the mail window.

## Close-out
- WC1 deletes this file; the drawing folder and its memory file stay.

Related: docs/memory/workspace/workspace-channel-cards-drawing.md, docs/memory/workflow/decisions-made-workspace-65.md, docs/memory/workspace/mail-card.md, docs/memory/workspace/poll-box.md
