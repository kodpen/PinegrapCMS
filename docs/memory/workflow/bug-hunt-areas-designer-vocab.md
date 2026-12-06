---
name: bug-hunt-areas-designer-vocab
description: Bug hunt of the designer's Bootstrap vocabulary (2026-12-06): two faults in the JavaScript reader fixed (lost options behind comments, refused data attributes offered); what read clean
module: designer_vocab
---

## Which area was it?
- `includes/fn/designer_vocab.php` (the readers behind `assets/js/designer_vocab/bootstrap5.json`), `tools/build_designer_vocab.php` and `tests/designer_vocab_test.php`. Shape of the file: `designer/designer-bootstrap-vocabulary.md`.

## What was fixed?
- A `//` comment after a member of `Default`/`DefaultType` joined the next member, which then failed to parse: Carousel had no `keyboard` option and ScrollSpy no `rootMargin`, nor `data-bs-keyboard` / `data-bs-root-margin`. Comments are now stripped first (`pg_designer_vocab_js_strip_comments()`).
- Tooltip and Popover offered `data-bs-sanitize`, `data-bs-allow-list` and `data-bs-sanitize-fn`, which Tooltip's `_getConfig()` deletes (`DISALLOWED_ATTRIBUTES`): the attribute did nothing. The reader now reads that set and gives those options no attribute; they stay in `options`.

## What read clean?
- CSS splitting (strings, brackets, `@media`/`@supports` chains, comments), compounds and `:not()` exclusion, breakpoints, responsive pairs (size modifiers kept out), `p` choice (top level over `@media`), tokens (no `[data-bs-theme=dark]` property is set twice with different values in 5.3.8, so first-wins for `d` gives the cascade's value), methods, statics, events and `data-bs-dismiss` of all twelve components against the 5.3.8 sources.

## What was left, and why?
- Carousel's `data-bs-slide` gets no values: the source compares `Manipulator.getDataAttribute(this, 'slide') === 'next'` and `prev` is only the else branch, so a reader would find `next` alone. Not a fault of the reader's rules; left.
- Option values such as `data-bs-backdrop="static"` or `data-bs-auto-close="outside"` are not listed: they are config values, not attribute literals in the source (the file's rule).
