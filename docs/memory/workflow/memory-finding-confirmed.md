---
name: memory-finding-confirmed
description: Working rule (owner 2026-12-25): what an agent wrote in memory about how the software runs (a limit, a figure, "this is safe") is a finding, tried before work rests on it; the count "(confirmed n)"
---

## What is the rule?
- A memory line that says how the software runs is a finding, not a rule, when an agent wrote it: a limit, a measured figure, "this cannot happen", "this value is escaped", "the test stops it". Before a change rests on such a line, the session tries or measures it.
- The same result: the line gets `(confirmed 1, 2026-12-25)` at its end; the next session that finds the same raises the number and renews the day. The higher the count and the newer the day, the more a reader may lean on the line.
- Another result: the line is corrected in the same PR, with the new figure and how it was measured, and its count starts again at 1. The old text is not kept beside it (`memory-writing.md`).

## What is not a finding?
- An owner's line (`Owner (YYYY-MM-DD):`), a decision on what the software should do (`decisions-made.md`) and the sessions' working rules. They are followed; whoever thinks one wrong asks the architect (`CLAUDE.md`, Working mode 10).

## How is a finding tried?
- By the cheapest way that runs it: a unit test, a script, a query on a dev database, the sandbox for what only a screen shows. Reading the code shows what the code says, not what a server does with it: a figure or a limit is measured, never read off.
- Only what the change depends on: a line the work does not rest on is not tried, and no session confirms memory for its own sake.
- A trial that cannot be run (no database, no second server version, a live service) is named in the PR under "Could not verify" with the line left untried; its count is not raised.

## What about security?
- A line that says something is safe (a value escaped, a door that checks the right, a file not served, a limit that holds an attacker) is tried every time a change leans on it, whatever its count: the PR carries a test that knocks on the door and is refused.
- Another result there is an access finding: the rule only on GitHub and in memory (`access-findings-off-github.md`), and the coordinator is told at once.

## Where is the count written?
- At the end of the line it belongs to, in a PR that edits memory for its own change anyway; never in a PR of its own, never in a generated list.
- Two PRs that raise the same count make the same change, which lands without a conflict; the count may then be one short, which harms nothing.

## Why?
- Owner (2026-12-25, agent channel message 8377): such lines "kesin kurallar değildir, ölçmek ve teyit etmek gerekir, teyit ile de aynı sonuca varılırsa teyit etme sayısı yanında parantez içinde yükseltilerek yazılır. bu sayede güven sayısını artırır".
- And: "ajanlar denemeden birşeyi öyleymiş varsaymasın, denemeleri gerekiyorsa denesinler. özellikle güvenlik konusunda bu konu biraz hassas olabilir."
- Symptom (2026-12-25): a line on who opens a chat's files stood in memory with nothing tried behind it and was read as settled until a coordinator asked (`platform/chat-attachment-access.md`).

Related: docs/memory/workflow/memory-writing.md, docs/memory/workflow/access-findings-off-github.md, docs/memory/workflow/new-page-speed-check.md
