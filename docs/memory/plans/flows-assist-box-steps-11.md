---
name: flows-assist-box-steps-11
description: Plan flows-assist-box, the job tab arm: AB17, AB18, AB25, AB27, AB19 in their order beside the areas arm, the five terms it keeps in the shared files, and which lines wait for the architect
---

## Which steps?
- Done: AB17 #13812, AB18 #13850
- AB25 (M) `free` once AB15 of the areas arm has landed: creating a form and its fields.
- AB27 (M) `free` New records and products; a checklist in the instruction.
- AB19 (M) "Try" for the box.

## Who builds it, in which order?
- One after the other, each waits for the one before it. This plan's holder marks lines `free`.
- AB19 carries no mark: before it is given out the coordinator names the architect in the agent channel, who reads the hunks of the areas arm's open PR and says where the step goes; it changes the write path.
- What each builds: `flows-assist-box-steps-7.md` (AB17 to AB19), `-steps-9.md` (AB25, AB27).

## What does the arm keep beside the areas arm?
- One PR of this arm at a time beside the areas arm's open PR (`workflow/held-file-registry-rows.md`). Architect (2026-12-05, agent channel message 725):
1. A tool's code stands in the step's own new module. `assist_jobs.php` gets two things only: the tool's row at the very end of the `ws_assist_tools()` array, after `ask_question`, and a one-line `case` at the very end of the `switch` in `ws_assist_tool_run()`.
2. `ws_step_assist_normalize()` gets only the step's own keys, on lines of their own; the card's and the record's files only its own new function.
3. A tool-only step (AB17, AB18) does not enter `changes.php`, `assist_areas.php`, `assist_list.php` or `assist_diff.php`.
4. The PR's body names the areas arm's open PR, and `git merge-tree --write-tree` merges clean with its head.
5. A worker that needs more stops and asks the architect.
- Why the rows cannot meet: the areas arm puts its tool row and `case` right after `propose_change`'s, so `ask_question` stands between the two arms' lines.

## What does AB25 keep beside the areas arm?
- Architect (2026-12-06, agent channel message 767): not beside AB15 (#13859). AB25 fills the `form_new` row, adds a change kind and draws its own drawer; #13859 changes those places and adds the drawer's note lines and link label (`notes`, `open`) that AB25's drawer is built on.
- Once AB15 is in, beside the areas arm's next PR, with terms 1, 2, 4 and 5 above and:
1. `assist_areas.php`: only the `form_new` row, and one `require_once` above the translations module's comment line; the areas arm adds its own after the last one.
2. `changes.php`: one call of its module behind `function_exists` in each function it must enter, at that function's or switch's end (before the `return` of `ws_change_types()`, as the last `case`), never beside the translations and page text lines.
3. `assist_diff.php`: it uses the `notes` and `open` keys as they stand and changes no existing line; a line it would have to change is a question to the architect.
- AB27 stays behind AB25: its drawer is AB25's.
