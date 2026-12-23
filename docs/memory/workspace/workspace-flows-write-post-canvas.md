---
name: workspace-flows-write-post-canvas
description: The flow box "Write a post" on the canvas (palette row, form, problems, Try) and its switch "Publish without asking", which no assistant or connection turns on
---

## When is the box offered?
- In the palette's Assistant group while Pinegrap AI is ready and the site has a place for posts the person may write in. The places come from `ws_ai_posts_all_homes($viewer, true)`. When one is missing, a box already on a flow has a problem that says which.

## Who may turn "Publish without asking" on?
- A person on the canvas only. A draft written by "Describe it to AI", `propose_flow`, the API or MCP never carries the switch on; where the box had it on by a person's hand, it stays on and the change says so.
- Why: a post that goes live is read by nobody first, so the order for it is a person's own (`workflow/decisions-made-product-310.md`).

Related: docs/memory/workspace/workspace-flows-write-post-box.md
