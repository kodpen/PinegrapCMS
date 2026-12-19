---
name: decisions-made-workspace-84
description: Decisions made, workspace part 84 (2026-12-19): the conditions of a flow on a Data table ignore accents, as sorting and the Workspace search do
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-83.md`.

## Do the table conditions of a flow ignore accents? (owner, 2026-12-19, agent channel poll 324, channel message 4323)
- Before: the conditions (contains, is and the others) ignored letter case and the Turkish i/ı/İ but kept accents: "contains seker" did not find "Şeker", while sorting and the Workspace search ignore accents (#16734).
- Offered: ignore them; stay accent-sensitive. Owner: "Yok saysın".
- So: the conditions ignore accents. The row API, the "Read rows" box and the site's data views read through the same reader and behave the same. On a running site a condition may match more rows than before. No schema.
- The architect's, not his (channel message 4336, the answer under the poll): the folding is the one function sorting and the search use, with no second copy; the case and Turkish i rules stay.

Related: docs/memory/workspace/workspace-flows-condition-values.md
