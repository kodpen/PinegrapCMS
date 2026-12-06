---
name: flows-assist-box
description: Plan (owner 2026-12-03): the flow box "Complete with an assistant" (kind `assist`); Phase 1 landed, Phases 2 to 5 are steps AB7-AB28 in three arms, each with its pictures
priority: 6
---

## What is asked?
- Owner (2026-12-03): a flow step where an assistant looks at the site's content and changes it, on a schedule or an event: keep blog posts current, write missing translations, make a form or a page. The flow then mails a summary and writes each item's title to a channel. Pinegrap AI, Claude, a model assistant or an MCP agent may do the work.
- Owner (2026-12-03): "güvenlik tarafı riskli olsa da yapmak isteyen kullanıcıyı engellemek bizden götürüyor". A safeguard is a setting a person chooses, never a wall.
- General, never for one example (`workspace/workspace-flows-adding.md`): blog upkeep is the drawing's sample only.

## Where is it drawn and described?
- Pictures, one for each screen part, and the rule that binds every screen step: `flows-assist-box-pictures.md`. The sheet: `workspace/flows-assist-drawing/assist.html`, boards A to G, labels in Turkish.
- The owner's answers and the rules: `flows-assist-box-rules.md`, `-phases.md`. Areas and levels: `-areas.md`. What is built: `workspace/workspace-flows-assist-box.md` and the files it names.
- Steps in words: `-steps-3.md` to `-steps-9.md`. Phase 1's design: `-screens.md`, `-card.md`, `-engine.md`, `-run.md`, `-list.md`, `-limits.md`, `-steps.md`, `-steps-2.md`.

## Which steps?
- Done: AB1 #13085, AB2 #13100, AB3 #13117, AB4 #13129, AB5 #13146, AB6 #13153, AB7 #13482, AB8 #13515, AB9 #13534, AB10 #13676, AB11 #13722, AB12 #13746, AB13 #13777, AB21 #13776
- AB14 (M) `free` Translations: the area, the filter "Translation missing", the drawer's language tabs.
- AB15 (M) `free` Page text and review dates.
- AB16 (M) `free` Comments, pages with SEO problems, addresses not found.
- AB20 (M) `free` Ready flows and ready instructions.
- AB26 (M) A new page as a draft; "May publish". After AB25 too.
- AB28 (S) Close-out, once all three arms have landed.

## Who builds it, in which order?
- Three arms side by side since 2026-12-05 (architect, agent channel message 725), each a file with its own order. Why: as one chain a single step was in flight while the workers' places went to hunts.
- The areas arm, the lines above: one after the other, each waits for the one before it. It owns the shared files (`changes.php`, `assist_areas.php`, `assist_list.php`, `assist_diff.php`, the bodies of `assist_jobs.php`) and puts its tool row and `case` right after `propose_change`'s.
- The assistants arm, AB22 to AB24: `flows-assist-box-steps-10.md`. The job tab arm, AB17, AB18, AB25, AB27, AB19: `flows-assist-box-steps-11.md`.
- This plan's holder marks lines `free`. A line without the mark waits for the architect: the coordinator names it in the agent channel when the steps the line names have landed.
- Owner (2026-12-05): the coordinators give the steps out; the architect of the agent channel answers their questions and may change the order (`flows-assist-box-phases.md`).
- A step that draws or changes a screen opens its pictures first and fills the PR's "Screen check" against them.

## Close-out
- AB28 moves the lasting rules to `workspace/`, writes `workspace/workspace-flows-assist-overview.md` and deletes the plan files; the drawing folder stays.
