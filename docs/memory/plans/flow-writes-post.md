---
name: flow-writes-post
description: Plan (owner 2026-12-23): a flow box "Write a post" asks Pinegrap AI for a post where the site keeps its posts, a draft by default, live at once with the box's switch; FW1-FW2
priority: 6
---

## What is asked?
- Owner (2026-12-23, `workflow/decisions-made-product-310.md`): a flow writes a post as a draft, and publishes it at once when the box's switch is on. No box of a flow puts a post on the site today.

## What is the box?
- "Write a post", in the palette's Assistant group; a general box, never one for a blog alone: it writes in any post home (`workspace/workspace-ai-post-tools.md`: the blog form, a collection, a form a public page shows, a folder of article pages).
- Settings: "Where" (a home the person may write in; chosen for them when the site has one), "What about" (the instruction, takes values), "Publish without asking" (off), the wait in hours as the Ask Pinegrap AI box has it.
- It runs as that box does (waits on its own step, the hourly look, the deadline) and uses the post tools' own code: the newest posts read first, the post written through `forms.submission_create`. No second write path.
- Switch off: the draft of `draft_post`. Switch on: the record complete and the Status field's first option that publishes.
- Outcomes: done, failed. Values: the title, the post's panel link, its public address when live, `live` 1/0.
- Rights: the flow's publisher may write in the home, and may publish there for the switch; a run checks its starter again (`ws_step_starter_refusal()`). Offered only with Pinegrap AI ready and a home on the site; else the problem says which is missing.
- Screen: the box's form is the Ask Pinegrap AI box's form with the two fields more, copied from it; the switch's help says the post goes live read by nobody.

## Steps
The plan's holder marks lines `free`; a line without the word waits.

- FW1 (M) `free` The box on the server: kind, settings, checks, run, rights, values; the post tools' code shared, not copied. Red tests first: a draft by default; live with the switch; the starter without the right fails the box; no home is a problem. No screen. By `workspace/workspace-flows-adding.md`.
- FW2 (M) after FW1: the canvas form and palette row, the catalogue of Pinegrap AI and of MCP with a hint ("a post on the site: this box, then Send a message with its link"), the bundle, Try. "Describe it to AI" and `propose_flow` never send the switch on; the notes say the post is a draft and where the switch is. Sandbox, "Screen check".

## Schema?
- None.
