---
name: code-editor-parse-limit
description: The code editor's completion and Emmet right after opening, in a long text or on a slow computer: the parse is finished up to the cursor within a short limit, else no list; the limits, the figures
---

## Why does a completion parse before it asks its sources?
- The engine parses for 20 ms, at most 3,000 characters, when an editor opens; the rest follows in the background. `syntaxTree(state)` is the tree as far as that got, and in it a rule in a `<style>` further down is HTML text or nothing.
- Symptom (issue #23112, PR #23118): asked right after opening a text of 100,000 characters, or a short one on a slow computer, the completion offered HTML entries inside CSS or nothing, and Mod+E wrote `<m10></m10>` into a rule and tags into a comment or a `<script>`.

## How does it work? (`assets/js/pg_code_editor.js`)
- `_treeAt(cm, state, pos, limit)`: the state's own tree when it reaches the end of the cursor's line (500 characters at most), else `ensureSyntaxTree()` with the limit; null past it. A tree cut there names the same nodes at the cursor as the whole one (tried at every place of a mixed text).
- `_parsedState()`: `ensureSyntaxTree()` does not change the state's tree and the sources read it from the state, so they get `state.update({ filter: false }).state`. The view is not changed.
- `_parsedStateSoon()`: past the limit (`PARSE_STEP`, 20 ms) the slots answer with a promise and the parse goes on in such steps, 30 ms apart; the list comes when the cursor is reached. A typed key makes the ask void (`abort` with `onDocChange`) and the engine asks again; a wait ends after 10 s or when the editor is off the page.
- Emmet cannot wait: `PARSE_EMMET`, 100 ms for the one press, then nothing is expanded; the next press goes on from there.

## What did it cost? (Chromium, 2026-12-28, one machine)
- 112,000 characters, typed at once after opening, processor six times slower: from key to drawn frame median 56 to 61 ms and 95% within 126 to 139 ms; before 56 to 59 and 137 to 157. At full speed 14 and 24 ms; before 15 and 23.
- The right list right after opening: 180 ms at full speed, 0.9 s six times slower.

## What to keep in mind?
- New code in the facade that reads the tree at the cursor takes `_treeAt()`, never `syntaxTree()` alone.

Related: docs/memory/core/code-editor-completion.md, docs/memory/core/code-editor-emmet.md
