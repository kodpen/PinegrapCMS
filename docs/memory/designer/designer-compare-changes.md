---
name: designer-compare-changes
description: Compare's change reader (pg_compare_changes.js, PgCompareChanges): two designer trees in, plain-words changes with their place out; matching, kinds, order, rows, texts
---

## Where does it live, and what does it read?
- `pinegrap/assets/js/pg_compare_changes.js`, `window.PgCompareChanges` (CL1 of plan `designer-compare-live`, #11539). Pure: no DOM, no request. The designer part `compare` loads it on first use.
- `read(before, after, texts)`: the live tree and the draft, each a node, a list of nodes or their JSON text. Answers `{ state, changes }`; `state` is `changed`, `same` ("Nothing has changed"), `new` (no live tree: the page was never on the site, draft shown alone) or `unreadable` (a side that is no tree, or no draft).

## How are elements matched?
- By `_id`. Without one, by place: `#` and the child indexes from the top (`#0.2`). A second element with the same id goes by order: `id#2`, `id#3`. The change's `node` is the id (the key when there is none), `key` the matching key.

## What is a change?
- `{ kind, code, node, key, text, what, name, side, parent, section, place, words, count, before, after }`.
- `place`: the section's words ("Section: Welcome", "Header"), empty for a section itself; `words`: the element's label or text, cut at 40. `kind`: `added`, `removed`, `moved`, `words`, `picture`, `link`, `look`, `other`. `side`: where the place is found, `after` (draft), `before` (live page) or `both`. `section`: id of the nearest section-like element (section, article, aside, header, footer, nav), else its block under the top. `count`: elements of an added or removed subtree.
- An added or removed subtree is one change at its top. Moved: to another parent (`moved_into`, "Heading moved into Section: Prices"; the page's top level: `moved_top`), or out of the longest run of siblings (a list's top nodes too, #17094) that kept their order (`moved_up` / `moved_down`); one only pushed along is not moved.
- Prop changes, at most one change per kind per element. Words: `text`, `html`, `title`, `tooltipTitle`, with old and new plain words in `before` / `after`; the same words in new markup are a look change. `alt` is words with "Picture description changed". Picture: `src`, `srcset`, `poster`. Link: `href`, `target`, `rel`. Look: `tag`, `cssClass`, inline style, `_styles`, `_fx`, grid and size props (`LOOK`). A changed `type` or any other prop is `other`: never dropped.
- Not compared, as they never reach the site: `_label`, `_labelDetail`, `_labelExpand`, `customName`, `_notes*`, `_locked`, `_expanded`, `_editable`, `starterKeep`, `partOf` and the editor's marks (`designer-compare-reader-skips.md`). An empty value (`''`, null, false, `[]`, `{}`) equals a missing one.

## In which order, and what are the rows?
- Most visible first: added, removed, picture, words, moved, link, look, other; within a kind, document order (removed in the live page's order).
- `rows(changes, texts)`: what the list draws (`designer-compare-what-changed.md`); look and other changes of more than one element are one row each ("Look changed (3 elements)", "Other changes (2)") with `nodes`, `changes` and the `place` they share; every other change is its own row.

## How are the sentences translated?
- English fallbacks in `TEXT` (`texts()` lists them): codes `added`, `added_named` ("Section added: Prices", from `_label` unless it only repeats the kind), `removed`, `removed_named`, `moved_*`, `words`, `words_text`, `other_text`, `other_link` (`options-text-without-codes.md`), `alt`, `picture`, `link`, `look`, `other`, `look_rows`, `other_rows`, `place_named` and the element words `kind_*` (Heading, Text, Picture, Section…). Placeholders `{what}`, `{name}`, `{where}`, `{count}`. The window hands `_sdT()` translations in as `texts`.

## How fast, and where is it tested?
- About 3 ms on the 1,539-node fixture (Node 22, median of 25, `designer-performance.md`), equal or reordered. It runs only when Compare's Look tab opens; the editor's open and edit do not load it.
- `tests/designer_compare_changes_test.php` (Node): states, every kind, editor props, entities, rows, places, texts, ids, the big fixture.
