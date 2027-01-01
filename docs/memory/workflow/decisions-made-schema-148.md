---
name: decisions-made-schema-148
description: Decisions made, schema part 148 (2027-01-01, owner poll 14466): what a deleted agent wrote stays under its old name for a guest and the team; the small table ws_agents_deleted (#24022)
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-147.md`.

## Does a guest go on reading what a deleted agent wrote? (owner, 2027-01-01, poll 14466)
- Before: an agent deleted in Site Settings vanished from a guest's page with every line it had written, a reply to it lost its quote and its tag read "@Application"; the team went on reading the lines as the application's (#24022).
- Owner: it stays, under its old name, with the AI mark and the word that it was deleted; the quote and the tag keep the old name; the team's screen shows the same name, so the two screens do not say different things. The question of the delete says so. Chosen having read that it may need a small database addition.
- Decided: one table `ws_agents_deleted` in 2026.11.0 (step 11.0.471): `app_id`, `kind`, `handle`, `name`, `created_at`, `deleted_at`, a row for each delete.
- Why not the requests it answered: they hold no name, and what it wrote of its own accord is not among them.
- Why not a status "deleted" on the agent's row: most places that read `ws_agents` do not ask the status, so it would come back there, and its handle would stay taken.
- Why not the application's row: the name would go when the application is deleted too.
- Architect (2027-01-01): what the application writes while it is no agent shows to a guest at no step, also after it is made an agent again and that one is deleted. That is why there is a row for each delete and why it holds both times.
- Running sites: no published version has agents on the guest page, so no row is filled for an earlier delete.
- Built by #24195: `workspace/deleted-agent-lines.md`.

Related: docs/memory/workflow/decisions-made-schema-147.md, docs/memory/workspace/deleted-agent-lines.md, docs/memory/release/open-version-creates-last-shape.md
