---
name: studio-assistant-replace-place
description: Find and replace and "Place a component" as Assistant operations (SA6): replace_text_many and its hits, place_component (block, shared component, My library entry), find_components
module: designer_ai_place
---

## What does replace_text_many do?
- Operation `{"op":"replace_text_many","pairs":[{"find","replace"}],"node","match_case","whole_word","regex"}`, at most 20 pairs; each pair is a `replace_text` (`_pg_dai_replace_text()`), all or nothing: a pair that finds nothing refuses the operation ("pairs[1] find: …").
- `match_case` is off unless given, as the Find and Replace window starts (`replace_text` alone keeps on). `regex` reads `find` as a regular expression the way `PGFindReplace.pattern()` does: any case, whole words by letters of any script, `$1`, `$&`, `$$`, `$<name>` in the replacement (`pg_design_ai_regex_pattern()`, `pg_design_ai_regex_expand()`); one that does not compile or matches empty text is refused; an empty match (`\b`) is skipped.
- Pairs that undo each other, a search that gives up: `assistant-replace-place-hunt.md`.
- Its hits: `pg_design_ai_apply_ops()` answers `hits` (find, replace, count, texts) a pair; the proposal keeps them in `steps.hits` and the card draws "3 texts replaced: “e-mail” for “email”" with the words list under it, before Apply. A words-only change for the API's own apply (`pg_design_ai_ops_words_only()`).

## What does place_component place?
- `{"op":"place_component","block"|"component"|"library":ID, parent+index | before | after}`, exactly one source. A shared component also takes `variant` (`pg_co_variant()`, any case) and `fields`: an open field's label (any case) or id => value, cleaned by `pg_co_clean_value()` into the place's `_place`.
- A shared component is written into the tree as a `shared_ref` (`sharedId`, `sharedName`, `_variant`, `_place`, empty children). Refused in a proposal for a shared component itself (it could place itself), and by `page_*` tools given `component_id`.
- A palette block (componentType) and a My library entry are built only by the Studio: the operation checks the id and the place, leaves the tree, and answers `place` (kind, id, name, parent id, before id).
- `ai_apply` hands it over; `aiBridge().place()` builds each as the palette does (`createFromPalette()`, `mylibrary`'s `place(id)`), wraps it as a drop (`_sdWrapForParent()`) and puts it before its sibling, else last in its parent, else last on the page, inside the Apply's undo step. One it cannot build: "A part the proposal places could not be built here; the rest was applied."
- Applied without the Studio (a set's Apply all, the Workspace, the API) such a proposal is refused: "This change places a palette block or a My library entry: open the page in the Page Design Studio and apply it there." The card says "Component placed: Features: Grid", a block under its translated palette label.

## Where do the ids come from?
- Tool `find_components` (words, optional): palette blocks read from the designer's sources (`pg_design_ai_block_catalog()`: every palette item line with `label: _sdT('…')` and `componentType`), the site's shared components that are not system widgets with their variants and open fields, and My library entries; 15 of each at most. Its work list line: "Looked for ready parts: “pricing”".
- Pinegrap AI's tools `replace_text_many` and `place_component` map to the operations (`pg_design_ai_tool_op()`); the guide's designer topic has one line each.

## Why did the guide's other lines get shorter?
- The designer topic was 4 bytes under its 4096-byte limit; the two operation lines were paid for by shortening other lines. The prompt is pinned by `tests/agent_guide_designer_test.php`.

## Where are the tests?
- `tests/designer_ai_replace_place_test.php`, `tests/designer_ai_replace_place_hunt_test.php`.

Related: docs/memory/designer/studio-assistant-details.md, docs/memory/designer/studio-assistant-drawing.md, docs/memory/designer/component-overrides-model.md, docs/memory/designer/designer-library-item.md
