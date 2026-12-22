---
name: pinegrap-ai-claude-parity
description: Plan (owner 2026-12-20): Pinegrap AI does all Claude and an app agent do, within the app's scopes and the asker's rights, asking for a permission as Claude does; PP1-PP22
priority: 6
---

## What is asked?
- Owner (2026-12-20): Pinegrap AI has no feature less than Claude or an agent, "uygulama anahtarının izin verdiği seviyede", and asks to widen a permission the way Claude does.
- Owner (2026-12-21, `workflow/decisions-made-product-271.md`): what it lacks is found by us (PP9, PP8), and it sees the screen by the person's own switch (PP10-PP12), and drafts a post where the site keeps its posts (PP13-PP14).

## What differs?
- Item by item: `pinegrap-ai-claude-parity-census.md`.

## Which steps?
- PP1 (M) The register and its test.
- PP2 (M) Inputs: images, files, PDFs.
- PP3 (L) Reading: the read families it lacks.
- PP3c (M) Reading: the kinds PP3b left out.
- PP3d (M) Reading: the Workspace reads PP3c left.
- PP4 (L) Writing, store and content.
- PP4f (M) Writing: the content and design routes PP4e left.
- PP4g (M) Writing: the store routes PP4d left.
- PP5 (L) Writing, Workspace: tasks, notes, flows, mail.
- PP5c (S) The register after PP5: no family names it.
- PP5d (M) A task's parts: cover, files, checklist.
- PP5e (M) Writing: files in a channel, office files.
- PP5f (L) Writing: the rest of a task and its board.
- PP5g (L) Writing: notes, note groups, plan items, status.
- PP6 (M) Channel: messages, pins, summary, polls.
- PP7 (S, the owner's platform) Model and gateway.
- PP8 (S, on the owner's dev site, the test coordinator's) The parity trial.
- PP9 (M) The census of what an answer leaves unfinished.
- PP10 (M) "Watch my screen" as text.
- PP11 (S) Looking again while working.
- PP12 (M) The screen as a picture.
- PP13 (M) A post where the site keeps its posts.
- PP14 (M) Article pages and the document card.
- PP15 (S) An assistant reads back what it made.
- PP16 (M) A record dropped into the writing box.
- PP17 (M) The panel lists' records dropped.
- PP18 (M) Claude's halves of the talk tools.
- PP19 (S) A "Think deeply" toggle in the writing box.
- PP20 (M) A person's own plans, read in their own talk.
- PP21 (S) The AI tokens left today.
- PP22 (M) A feedback draft.
- Done: PP3 #17339, PP4 #17349, PP5 #17286, PP16 #17316, PP17 #17346.


## Where is each step written?
- In `pinegrap-ai-claude-parity-steps.md` (PP1-PP3) and its numbered files: `-steps-2` PP4-PP8, `-steps-3` PP9-PP12, `-steps-4` PP13-PP14, `-steps-5` PP15-PP19, `-steps-6` PP20, PP4f, PP4g, `-steps-7` PP5e-PP5g, `-steps-8` PP21, `-steps-9` PP22.

## Which rules bind every step?
- Scopes and rights: a tool works only within the Pinegrap AI app's scopes (`ws_ai_app()`) and the asker's own rights, as `ws_ai_readable_types()` does now.
- Asking for a permission: on a scope it lacks, Pinegrap AI says which permission to grant and where (the app's row in Site Settings > Assistants and agents). The text is the `insufficient_scope` hint Claude gets (`pg_agent_guide_hint()`). No tool grants a permission; no second path.
- Writing (owner 2026-12-20, "yazma doğrudan yapılabilir"): through the leave card of `workflow/decisions-made-product-234.md` (For this job, This time, No). What cannot be undone (delete, send, post, payment, refund) asks every time.
- An answer offers a link button and never moves the person (`ui/assistant-panel-cards.md`).

- Both ways, for good (owner 2026-12-21, `workflow/decisions-made-product-272.md`): a step that gives Pinegrap AI a tool gives Claude its route in the same step, or names the step that does; and the other way round.

## Schema?
- No step needs one. A step that finds it does is stopped and the question goes to the owner's poll.

## In which order?
- New tools go in files of their own (`ai_parity.php`, `ai_files.php`, `ai_channel_tools.php`), with one registering line in `ai.php`.
- PP11 after PP10. PP4f and PP4g after PP4d. PP3d any time, PP20 after it. PP5e-PP5g after PP5c; PP5f after PP5d.
- Each step stays near 1,000 changed lines; a larger one is split.
