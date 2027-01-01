---
name: lang-count-in-scripts
description: Singular and plural of a count text a Workspace script fills: {suffix:N} becomes {sN} in ws_js_template(), an irregular plural takes a second key ending in _one
---

## How does a text a script fills get its singular?
- `ws_js_template('{var:1} member{suffix:1}', 1)` turns `{var:N}` into `{N}` and `{suffix:N}` into `{sN}`; the script's own filler empties `{sN}` when value N is 1 and makes it `s` otherwise (PR #21281).
- A new Workspace script with a filler of its own needs the same line, or `{s1}` stays on the screen.
- A verb or an irregular plural ("1 box", "1 person", "it") takes a second key `<key>_one`, which the script picks when the count is 1.

## What was the symptom?
- "1 members", "1 notes", "1 channels you could join", "1 rows" on an English Workspace (#20920).

## What do the other languages do?
- Turkish, German, Spanish and French leave the English ending out of their values. A `_one` key has its own singular in each of them.
- In German, Spanish and French a bare plural beside the figure reads "1 Zeilen" at one: write "Zeile(n)", "Datensatz/-sätze", "tarea(s)", "canal/canaux", or put the figure last ("Wartende Freigaben: 1") where an adjective or a verb has to agree. "3 of 8" and "3 / 8" keep the plural.

## Which test holds it?
- `tests/workspace_count_texts_test.php`: the fillers know the ending, no count of the channel screen stands beside a bare plural, and no Workspace wording of the three other packs does.

Related: docs/memory/core/lang-function-syntax.md
