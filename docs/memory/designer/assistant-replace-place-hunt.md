---
name: assistant-replace-place-hunt
description: Bug hunt of replace_text_many and place_component (2026-12-18): empty matches, pairs undoing each other, a search giving up, an escaped ~, a place inside a kept part
module: designer_ai_place
---

## What was fixed?
- Empty matches: a regular expression that also matches empty text inside a text (`\b`, a lookahead) put the replacement at every word's edge in a plain text and counted each; now skipped and uncounted, as `PGFindReplace.replace()` does (`pg_design_ai_replace_in_words()`). Markup texts already skipped them.
- Pairs that undo each other: pairs run in order, so "cat" -> "dog" then "dog" -> "cat" left "cat" everywhere and the card counted the first pair's words twice. A pair whose find would change the words an earlier pair writes is refused: "pairs[1] find: … would also change what pairs[0] writes" (`pg_design_ai_replace_clash()`). An earlier regular expression's replacement with `$` groups is not read.
- A search that gives up: a backtracking regular expression past PCRE's limit left that text unchanged while the rest changed; now the operation is refused ("the search gives up on some of the page's words"; `pg_design_ai_replace_failed()`).
- An escaped `~` (`a\~b`, valid in the window) closed the PCRE delimiter and was refused as not compiling; only an unescaped `~` is escaped now (`pg_design_ai_regex_pattern()`).
- A place inside a kept part: `before`/`after` a node inside a locked element, a widget or another island, or a `parent` inside one, wrote the new node into that part; `_pg_dai_position()` now refuses any island on the way down (`_pg_dai_kept_on_path()`, `design_keep_inside`). It serves `insert` and `move` too.

## What read clean?
- The card's hit count and Apply: both run `pg_design_ai_apply_ops()` (proposal against its base, Apply against the tab's tree or the page) through `pg_design_ai_apply_plan()`.
- Match case (off unless given for `replace_text_many`), whole word (letters of any script), the regex-only `$1`, `$&`, `$$`, `$<name>`; markup, attributes, scripts, `{var:N}` markers, bound and `<pg-keep>` texts are never written.
- place_component: an unknown or system-widget component (`pg_design_ai_component_target()` reads `system_region_config IS NULL`), a deleted library entry (`pg_library_get()`), a gone place id, new ids above the page's highest, a proposal for a shared component placing one, Apply without the Studio refused for blocks and library entries, Apply only by a designer (`pg_design_ai_user_may()`), Undo: one step taken before the tree and the Studio's places are written.

## What was left?
- `$\`` and `$'` in a regular expression's replacement are read by the window but left as written by the server (`pg_design_ai_regex_expand()`; needs the match offset).
- With several block or library places by `parent` + `index` in one proposal, a later index counts the parent's children without the earlier Studio-built parts, so it may land one place off; `before`/`after` are exact.
