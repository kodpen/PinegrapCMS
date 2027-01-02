---
name: design-proposal-compare-url
description: compare_url in an API design proposal: the full address that opens the Studio with the Compare window, for a proposal a client left on its own; when it is null, who may open it, no assistant needed
---

## How does a person find a proposal a client left on its own?
- By `compare_url` in the answer of `POST /design/pages/{id}/proposals` and in every read of the proposal (#24425): the program gives it to the person, and the agent guide's designer topic tells it to. Before, such a proposal (no request, no channel) was met on no screen.
- No screen lists the waiting proposals.

## When is it null?
- For a decided proposal, a shared component, a picture and a page that is gone: `pg_design_ai_compare_path()`, which keeps the channel button's rule `pg_design_ai_ws_compare_url()`. `api_design_proposal_out()` puts the site's address before it.

## Who may open it?
- The address is no secret: somebody signed out signs in first and lands on it, somebody without the design right gets a 403 (tried on a sandbox).

## Does it need an assistant set up in the Workspace?
- No, nor the Workspace. `pg_design_ai_editor_config()` is off without an assistant, and the link opened the page with no window; it is now on for a link whose proposal has a `compare_url`. The Assistant tab leaves by itself (`retireIfUnset()`), and the window's Apply works.

Related: docs/memory/designer/designer-proposal-compare.md, docs/memory/designer/designer-proposal-compare-channel.md, docs/memory/api/agent-guide-designer.md
