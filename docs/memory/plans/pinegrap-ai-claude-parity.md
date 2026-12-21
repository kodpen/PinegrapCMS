---
name: pinegrap-ai-claude-parity
description: Plan (owner 2026-12-20): Pinegrap AI does all Claude and an app agent do, within the app's scopes and the asker's rights, asking for a permission as Claude does; PP1-PP19
priority: 6
---

## What is asked?
- Owner (2026-12-20): Pinegrap AI, the software's own assistant, has no feature less than Claude or an agent, "uygulama anahtarının izin verdiği seviyede", and asks to widen a permission the way Claude does.
- The architect reviews it before any step is given out (channel, 2026-12-20).
- Owner (2026-12-21, `workflow/decisions-made-product-271.md`): what it lacks is found by us (PP9, PP8), and it sees the screen by the person's own switch (PP10-PP12), and drafts a post where the site keeps its posts (PP13-PP14).

## What differs?
- Item by item: `pinegrap-ai-claude-parity-census.md`.
- Claude and an app agent: the external API and MCP under their key's scopes, the request's files, the channel tools (`ws_channel_tools()`). Pinegrap AI: 37 tools (`ws_ai_tool_names()`).

## Which steps?
- PP1 (M) The register and its test.

- PP2 (M) Inputs: images, files, PDFs.

- PP3 (L) Reading: the read families it lacks.
- PP3c (M) Reading: the kinds PP3b left out.
- PP3d (M) Reading: the Workspace reads PP3c left.

- PP4 (L) Writing, store and content.

- PP5 (L) Writing, Workspace: tasks, notes, flows, mail.
- PP5c (S) The register after PP5: no family names it.
- PP5d (M) A task's parts: cover, files, checklist.

- PP6 (M) Channel: messages, pins, summary, polls.

- PP7 (S) Model and gateway.

- PP8 (S) The parity trial.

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

## Where is each step written?
- PP1-PP3 `pinegrap-ai-claude-parity-steps.md`, PP4-PP8 `pinegrap-ai-claude-parity-steps-2.md`, PP9-PP12 `pinegrap-ai-claude-parity-steps-3.md`, PP13-PP14 `pinegrap-ai-claude-parity-steps-4.md`, PP15-PP19 `pinegrap-ai-claude-parity-steps-5.md`.

## Which rules bind every step?
- Scopes and rights: a tool works only within the Pinegrap AI app's scopes (`ws_ai_app()`) and the asker's own rights, as `ws_ai_readable_types()` does now.
- Asking for a permission: on a scope it lacks, Pinegrap AI says which permission to grant and where (the app's row in Site Settings > Assistants and agents). The text is the `insufficient_scope` hint Claude gets (`pg_agent_guide_hint()`). No tool grants a permission; no second path.
- Writing (owner 2026-12-20, "yazma doğrudan yapılabilir"): through the leave card of `workflow/decisions-made-product-234.md` (For this job, This time, No). What cannot be undone (delete, send, post, payment, refund) asks every time.
- An answer offers a link button and never moves the person (`ui/assistant-panel-cards.md`).

- Both ways, for good (owner 2026-12-21, `workflow/decisions-made-product-272.md`): a step that gives Pinegrap AI a tool gives Claude its route in the same step, or names the step that does; and the other way round.

## Schema?
- No step needs one. A step that finds it does is stopped and the question goes to the owner's poll.

## In which order?
- `ai.php` is 6,927 lines with #17183 and PT1 open in it. New tools go in files of their own (`ai_parity.php`, `ai_files.php`, `ai_channel_tools.php`), with one registering line in `ai.php`.
- PP1 first. PP2 and PP6 after #17183 and PT1. PP4 and PP5 after PP1.
- PP9 any time, beside any step. PP10 any time; PP11 after it; PP12 after PP2 and PP10. PP13 after PP1, PP14 after it. PP15 and PP16 any time, PP17 after PP16, PP18 after PP1. PP19 any time.
- Each step stays near 1,000 changed lines; a larger one is split.
