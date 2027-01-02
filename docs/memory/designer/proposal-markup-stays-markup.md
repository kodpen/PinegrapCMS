---
name: proposal-markup-stays-markup
description: Markup that comes in with a design proposal is never run as code; what a designer writes in the editor is unchanged
---

## Does anything in a design proposal run as code?
- No. Markup that comes in with a design proposal stays markup when the proposal is applied and the page is drawn: no PHP, no renderer marker, no region tag. What a person sees of it stays as it was.
- What a designer writes in the editor (a Custom PHP element, a Custom HTML element) is unchanged, also on a page a proposal changes elsewhere.

## Where is the rule kept?
- `pg_design_ai_apply_ops()` ends with `pg_design_ai_tree_as_markup()` over the whole tree, so every operation is under it, one added later too. Apply, its preview and the API's dry run all run the operations again there, so a proposal kept from before is made safe when it is applied.
- `_pg_dai_harden()` does the same for markup made into nodes outside a list of operations; `pg_design_ai_place_fields()` for the values of a shared component's open fields.
- A new way in which a proposal's content reaches a page outside those calls `pg_design_ai_as_markup()` on each string drawn unescaped. The renderer's raw props are a content node's `text` and `html`; the element's name counts too.

## What becomes of such a part?
- What a browser makes of it: a PHP tag between elements a comment, in an attribute its characters, a `<!--pg-` marker an inert comment, a region tag a `<bdi>` holding its words (`pg_di_content_code_as_text()`, `pg_di_content_tags_as_text()`).
- The proposal's list of what was left out then names `code`.

## What if the element already held a designer's code?
- It stays. Words around the code may change; a change that reaches into the code itself is not made, and the element keeps its stored text.

## Tests?
- `tests/proposal_markup_stays_markup_test.php`. The names of the elements the page render fills in are `PG_DESIGN_AI_REGION_TAGS`: a new one is added there.

Related: docs/memory/core/php-regions-eval-and-content.md, docs/memory/designer/legacy-content-tags-text.md
