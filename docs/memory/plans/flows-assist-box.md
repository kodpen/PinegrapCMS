---
name: flows-assist-box
description: Plan (owner 2026-12-03): the flow box "Complete with an assistant" (kind `assist`): an assistant checks and changes site records and reports on a work card; Phase 1 steps AB1-AB6
priority: 6
---

## What is asked?
- Owner (2026-12-03): a flow step where an assistant looks at the site's content and changes it, on a schedule or an event: keep blog posts current, write missing translations, make a form or a page. The flow then mails a summary and writes each item's title to a channel. Pinegrap AI, Claude, a model assistant or an MCP agent may do the work.
- Owner (2026-12-03): "güvenlik tarafı riskli olsa da yapmak isteyen kullanıcıyı engellemek bizden götürüyor". A safeguard is a setting a person chooses, never a wall.
- Why a new box: "Ask Pinegrap AI" `ai` only writes text, "Ask an agent" `agent` only brings an answer, "Change a record" `change` changes one record the flow already knows.
- General, never for one example (`workspace/workspace-flows-adding.md`): blog upkeep is the sample of the drawing only.

## Where is it drawn and described?
- Drawing: `workspace/flows-assist-drawing/assist.html` with its dark and light pictures, boards A to E, labels in Turkish. It shows the whole feature; Phase 1 builds a part of it.
- In words, with the English labels: `flows-assist-box-screens.md` (box, tabs) and `-card.md` (work card, job record). The owner's answers and the rules: `-rules.md`, `-limits.md`. Tables and modules: `-engine.md`. How a job runs: `-run.md`, `-list.md`. Steps: `-steps.md`, `-steps-2.md`. Phases 2 to 5: `-later.md`.
- Where drawing and words differ the drawing wins for the layout, the words for what Phase 1 leaves out.

## Which steps? (Phase 1)
- AB1 (S) Schema: the two tables and the two columns.
- AB2 (M) The box: kind `assist`, the palette group "Assistant", the Job and Outputs tabs, checks, catalogue.
- AB3 (M) The job engine: one job, the instruction and memory texts, the gate, Pinegrap AI and model assistants.
- AB4 (M) Over a list: record sources, filters, the cursor, skipping what has not changed.
- AB5 (M) The work card: live progress, approving in one place, outcomes and outputs.
- AB6 (M) The run record: a job's log, counts and tokens in the run view.

## Who builds it, in which order?
- One after the other, each waits for the one before it: every step builds on the tables and the module of the step before.
- This plan's holder marks lines `free`: a step is a coordinator's to give out only once its line above carries that word. Phase 1 is built by the owner's own line, the sessions he started for it on 2026-12-03 (a working arrangement, as `workflow/design-template-owner-line.md` is for templates).
- AB2, AB5 and AB6 change a Workspace screen: each opens it on a sandbox and fills the PR's "Screen check".
- Each step writes what it built into `workspace/workspace-flows-assist-box.md` (AB1 starts the file) and corrects it; AB2 adds the box's line to `workspace/workspace-flows-overview.md`.

## What does Phase 1 end with?
- A published flow runs the box at a time or on an event. Pinegrap AI or a model assistant reads a form's submitted records (a blog's posts) or pages one by one and proposes changes; a person approves them on one work card; the flow goes on by the outcome, with the changed items as a list a "For each" box can walk.
- Nothing is written to a record without a person's yes: the box only proposes until Phase 2.

## What is not built in Phase 1?
- The Permissions and Limits tabs, applying without a yes, undo, the site-wide card, the difference drawer, answering a question on the card, translations, comments, SEO, web sources, the trial, ready flows, Claude and agents: `flows-assist-box-later.md`. A tab or button of those is not drawn until its step.

## Close-out
- AB6 landed on 2026-12-04 (PR #13153): Phase 1 is whole. Phase 2 waits for the owner's word; the architect then cuts it into steps. At the feature's end the plan files are deleted; `workspace/workspace-flows-assist-box.md` and the drawing stay.
