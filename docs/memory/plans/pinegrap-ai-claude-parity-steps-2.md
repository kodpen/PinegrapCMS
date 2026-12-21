---
name: pinegrap-ai-claude-parity-steps-2
description: Steps PP4-PP8 of plans/pinegrap-ai-claude-parity.md: writing in the store and content, writing in the Workspace, channel tools, model and gateway, the parity trial
---

## What does PP4 change?
- A write tool for each store and content family of the census, or a field of an existing one; `propose_change` stays for what the asker may not write.
- Each write passes the leave card (`workflow/decisions-made-product-234.md`). A delete, a campaign send or a refund asks every time.
- The design routes Claude has are checked against the Studio tools; a missing one gets a tool.

## What does PP5 change?
- Tasks: create, change status and assignee, close. Notes: write and change in place. Tables: a row. Flows: switch on or off, run. Plan items. Memory.
- Mail: a reply is drafted; sending asks every time.

## What does PP5c change?
- PP5a (#17272) and PP5b (#17286) landed, and `ws_ai_parity()` still names PP5 on four families: files, tasks, notes, plans. The register is the measure (PP1), so PP5 is not finished while it does.
- For each of the four: list the family's write routes Claude has beside Pinegrap AI's tools. Where every write has its tool the line is cleared, with the test. A write that is missing is added through the leave card, or named with the step that owes it.
- About 300 lines; more than that is split and said in the PR. After PP5b.

## What does PP6 change?
- Messages: post in a channel the asker may post in, edit or delete its own, react, schedule.
- Pins (#17192): `pin_message` / `unpin_message` through `ws_channel_pin_message()`, only when the asking message asks and the asker may pin; the line names Pinegrap AI and the asker. The API's routes take a person's own session only, so the @Claude routine gets the same rule as a route of its key.
- The channel summary and topic through the channel's own save.
- Polls: given when the owner lifts `not_for.assistants`.

## What does PP7 change?
- Haiku 5.5 for every job for now (owner 2026-12-20). The site names the job as now; file parts reach the gateway (platform work).

## What does PP8 change?
- The same 20 requests to @Claude and @ai on dev before each release that changes either side: reading, writing, an image, a PDF, voice, a canvas, a live page, a pin, a permission it lacks. A failure of Pinegrap AI where Claude succeeds becomes an issue.
- Architect (2026-12-21): each request is asked twice, in the panel's Assistant column and in a Workspace channel, and passes only when the person can finish the work from the answer where it stands (a card that cannot be opened fails, #17206).
