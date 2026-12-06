---
name: flows-assist-box-steps-9
description: Plan flows-assist-box, steps AB25 (creating a form and its fields), AB26 (a new page as a draft, "May publish"), AB27 (new records and products, a checklist) and AB28 (close-out)
---

## What does AB25 build?
- Picture: `diff-form`. Read first: search `docs/memory/*/INDEX.md` for "custom form"; `flows-assist-box-areas.md`.
- No route or tool makes a form today: a change kind `form_new` whose apply makes the form as the Forms screen's "New form" does (a draft page with one Custom Form block: `flows-assist-box-form-home.md`; never its own SQL), and whose undo deletes the form while it has no record. Area `form_new`; a deletion with records is tier 3.
- The tool `propose_form` (name, fields {label, type, required, choices}, what happens on submit); field types are those the form editor offers.
- The drawer: "New form · 5 fields · not made yet", the pill "New", a table "Field", "Type", "Required", "Why:", "On submit:", the foot "Approve and make", "Edit", "Dismiss".
- Tests: the fields' check (unknown type, no label, too many); undo with and without records. Sandbox: a form made from an instruction.

## What does AB26 build?
- Pictures: `diff-newpage`, `permissions` ("May publish"), `ready-flows` (the ninth flow). Read first: the `designer/` README, `designer/design-replace-text.md`.
- Area `page_new`: the tool `propose_page` (title, folder, the template page, texts for the template's text places, a form to place). The page is a copy of a page the box names as its template ("Template page" on the Permissions tab's row, required for the area); the assistant writes words, never layout.
- Always made as a draft, out of search. The switch "May publish", "puts the draft on the site" (`publish`, default off) under the Permissions tab's rows; gate line seven. With it on, publishing is a second change after the draft.
- The drawer: "New page · <address> · opens as a draft", "The page's content", "Page information" (template, title, description, "In search: off (draft)"), "Publishing:", the foot "Approve and open the draft".
- The ninth ready flow "Event form and page" (started by hand; a form and a draft page).
- Tests: a template's text places; the draft's state; publish refused with the switch off.

## What does AB27 build?
- Picture: `instruction` (the checklist and its two card rows). Read first: the `commerce/` README.
- The action create for `records` (a new record of a chosen form) and `products` (a new product, never published and with no price unless tier 3 is on); the tool `propose_record`. The drawer shows a new record as AB25's does a form.
- A checklist: every line of the instruction starting with "[ ]" is a check. The assistant marks each for each record or says why it could not; the note under the field says so. The card's row shows "3 / 3" and the reason of a check not met; a value `checks` for the boxes after.
- "Applies" with a check not met is `propose`.
- Tests: reading the checklist; the row's count; the level lowered.

## What does AB28 do?
- Close-out, no code. Moves this plan's lasting rules (the owner's words, the gate's order, the areas, the settings' keys) into `workspace/workspace-flows-assist-*.md`, one topic a file; writes `workspace/workspace-flows-assist-overview.md`; puts the owner's decisions into `workflow/decisions-made.md`; deletes every `plans/flows-assist-box*.md`. The drawing folder `workspace/flows-assist-drawing/` stays.
- Names in its PR the user documentation pages the feature needs (`workflow/user-docs-pages.md`) and the changelog's `[NEW]` line.
