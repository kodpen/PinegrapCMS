---
name: site-keeper-asked
description: An assistant is asked for a Site keeper (site_keeper_asked.php): which words name it, the site's own text above the answer in each state, what the assistant is told, where it does not stand
---

## What does a person get who asks an assistant for a Site keeper?
- The site's own translated words above the answer, never the model's: what the keeper does, how it stands here and the way on. Before, "set up a site keeper that looks at the site every morning" was answered with a draft flow alone, and "is it open here" with the firewall and the Security Scan (seen with the real model, 2026-12-28).
- Architect (2026-12-28): that no assistant answers so with a flow alone is a condition of the keeper's opening. It is said also while the version has none, which corrects "until then an assistant says nothing of it".

## Which states are there? (`ws_keeper_asked_state()`)
- `closed` (`WS_SITE_KEEPER_OPEN` false or no table): not open in this version yet, the contact page.
- `licence` (not offered, `plans/site-keeper-offered.md`): not open here yet, the reason, the contact page. Pinegrap AI has the same check, so a model assistant, Claude or an agent says it.
- `offered`, none set up: an administrator gets the link to `site_keeper.php`, anybody else reads that an administrator can set it up.
- `has`, `lapsed` (one is set up, the second no longer offered): the assistant answers in its own words what was asked of it; the site's sentence is added only when the answer does not name the keeper at all.

## Who is told, and what does it cost?
- `ws_keeper_asked_told()` adds its lines only to a request whose words name the keeper (`ws_keeper_asked()`: Turkish, English, German, French, Spanish; "bekçi" alone is a watchman and does not count). No tool and no line of the system text was added, so the step size of any other request is the same.
- Pinegrap AI and a model assistant: `ws_ai_start()`, and `ws_ai_deliver()` puts the words above the answer. Claude: `ws_ai_briefing()`, and its answer in a channel or a talk is put right the same way. An agent's brief (`agent_queue.php`) and Claude's answer in a note or on a task are only told to begin with them.
- Not for a flow's job, the digest, the Studio and an MCP server's alias (`ws_keeper_asked_answer()`).
- The words are in the request's language where it is surely Turkish or English, else in the panel's.
- A request that asks for the same work without the name ("look at the site every morning") gets no such line.

Tests: `tests/site_keeper_asked_test.php`. Tried on a sandbox in all five states with made-up answers; no real model.

Related: docs/memory/workspace/site-keeper-row.md, docs/memory/workspace/workspace-ai-step-size.md
