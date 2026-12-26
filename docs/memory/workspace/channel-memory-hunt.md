---
name: channel-memory-hunt
description: Bug hunt of the Workspace channel memory (#16631): the two faults fixed (pinned lines in the brief, the Memory tab's expiry), what read clean, what was left
---

## What did the hunt fix?
- A pinned channel record left out of an agent's brief: in an agent channel the general memory's lines are laid out first, and its unpinned lines could fill `WS_MEMORY_DIGEST_MAX` (6000) alone, so the channel's pinned records never reached the agent. `ws_memory_digest()` now gives the pinned lines of both memories their room first, then the rest; the order, headings and line shapes stay. Test `test_workspace_memory_digest_pinned_lines_fit_first`.
- An edit in the Memory tab moved the expiry: the form's date field holds a day, saved as its 23:59:59, so an expiry an agent set to 10:00 moved to the day's end on every edit, and an expired entry was refused ("must be in the future") unless the day was cleared. The form sends `expires_kept=1` when the day is as it opened; `ws_memory_panel_expiry()` keeps the stored moment. Test `test_workspace_memory_panel_expiry`.

## What read clean?
- Reach: `ws_api_memory_or_404()` (a channel record only through a channel the caller reads, a general one only through `ws_api_memory_general_reach()`), the panel's save (a record of another memory refused), delete and move (post right, agent channel), Claude's application held to its allowed agent channels.
- A PATCH keeps tags, project and expiry it leaves out (`ws_memory_check()`'s `$pick`); an unchanged past expiry is not refused; an unchanged write writes nothing.
- Expired records: out of the brief (`ws_memory_rows(…, false)` and the digest's own check), out of the API list and search unless `expired`; the Memory tab's search shows them on purpose.
- Writers: the API names the application (`ws_api_memory_writer()`), the panel, /memory and the note a person; the note's "by" line and `ws_memory_writer_name()` follow the kind.
- Text cuts: titles, first lines, snippets and /memory's title cut by characters (`mb_substr()`), never mid-character; brief lines are left out whole, never cut.
- Turkish: tags and project keys fold İ before lowering; the search folds I, İ, ı, i on both sides in a Turkish site.
- Projects are text on the record, not rows: no record can point at a deleted project.

## What was left?
- A decision line is never cut: one very long newest decision fills the budget and holds back the older ones (the "never cut" rule of the digest); not changed.

Related: docs/memory/workspace/channel-memory.md, docs/memory/workspace/workspace-memory-form-drawer.md
