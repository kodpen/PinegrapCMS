---
name: design-replace-text
description: The proposal operation replace_text: an agent changes a page's words without the element's whole text; what it reads, letter case, whole word, the refusal design_text_not_found, the dry run's steps
---

## What is it for?
- Plan agent-page-words, step PW2 (#12829; owner 2026-12-02): an agent changing one sentence had to read the page, find the node and send the element's whole text with `update`. Now `{"op":"replace_text","find":"…","replace":"…"}` in `design.proposals.create` replaces words wherever the page shows them.
- Optional: `node` (only that element and what it holds), `match_case` (default true: exact letters), `whole_word` (default false). No regular expression: every character is literal.

## Which words are read?
- The texts the Find and Replace screens read (`pg_tr_node_fields()`, `tree-search.md`): a content element's text, a semantic text, alt and worded fields. Never a class, an id, an address, a condition's value or a bound text.
- A `<pg-keep>` part (`pg_design_ai_island_kind()` not empty) is skipped with its inside; a `node` that is one, or lies inside one, is 422 `design_keep_inside`.
- In a content element's markup only the words between tags: entities read as their letter ("&" finds "&amp;"), a match never crosses a tag, the replacement goes in encoded (`<` as `&lt;`, a no-break space as `&nbsp;`).
- A typed space (or several) finds any run of white space: a line break, spaces, a no-break space, as the page shows one space (before #13135 only one space or a no-break space).
- A semantic element's text with children is a sentence with values: its `{var:N}` markers place the children and are never read (`pg_design_ai_replace_in_sentence()`); before #13135 "1" -> "one" made `{var:one}`, printed as text.
- `match_case` false reads i, I, İ, ı as the panel's search does (`pg_search_ci_pattern()`); a whole word has no letter, digit or `_` beside it.

## What is refused?
- No match: 422 `design_text_not_found`, field `ops[N]`, hint "read it with design_pages_get and copy them, or set match_case false" (`agent-guide-hints.md`).
- Words found that already read as asked (`match_case` false, "monday" -> "Monday" on a page with "Monday"): `design_op_invalid`, "already reads … nothing would change" (before #13135 `design_text_not_found`).
- Empty `find`, no `replace`, either over 1,000 characters, or `replace` equal to `find` with `match_case`: `design_op_invalid`. An unknown `node`: `design_node_unknown`.
- A search that gives up on any text (PCRE's backtrack or stack limit, a regular expression of `replace_text_many`): `design_op_invalid`, "the search gives up on some of the page's words"; before the 2026-12-18 hunt that text stayed as it was while the others changed (`pg_design_ai_replace_failed()`).

## What does the dry run show?
- One step line: matches and texts counted, then up to ten texts as `id: "before" -> "after"` (a field other than text named after the id), each cut at 200 characters, then "and N more".

## Where is it?
- `_pg_dai_replace_text()` and its helpers `pg_design_ai_find_pattern()`, `pg_design_ai_replace_in_markup()`, `pg_design_ai_replace_in_sentence()`, `pg_design_ai_replace_in_words()` in `includes/designer_ai.php`. Tests: `tests/designer_ai_replace_text_test.php`.
- The guide's operations line comes from `pg_design_ai_ops_guide()` (`agent-guide-designer.md`).
