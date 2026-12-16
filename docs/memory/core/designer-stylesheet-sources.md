---
name: designer-stylesheet-sources
description: The visual designer's stylesheet from several sources (LF5): style_designer.txt, a new style_designer_<topic>.css, the @layer custom block, a part's own stylesheet, the reader tests use
module: asset_lists
---

## How is the designer's stylesheet served?
- `style_designer.min.css`, built by `tools/build_css.php` from the sources `includes/asset_lists/css/style_designer.txt` lists (`css-bundles.md`). The landing builds it; a PR never commits it.
- `pg_designer_stylesheet_tags()` (`includes/designer_screen.php`) prints one `<link>` per file of `pg_css_bundle_files()`: the `.min.css` when minified and present, else each source (`src` mode, or before the first build), each `?v=` its mtime (`pg_designer_asset_stamp()`).
- Before LF5 the screen linked `style_designer.css` unminified; since LF5 it gets the minified copy (about 520 KB to 400 KB).

## Where does a new designer rule go?
- A new `assets/css/style_designer_<topic>.css` (Pinegrap comment header) and one line in `style_designer.txt`, at its place in the cascade (usually last). `style_designer.css` stays first: it holds the `--sd-*` tokens.
- The name `style_designer_<topic>.css` is required: `tests/asset_lists_test.php` checks it, and `tools/bs6_rules.php` reads that name as the editor's file.
- Each source is whole, because in `src` mode each is its own `<link>`. Lines 14 to 8845 of `style_designer.css` sit in one `@layer custom { … }`; the rest is unlayered and beats any layered rule. A new source opens its own `@layer custom { … }` for rules of the layer, outside it for rules that must win.
- A cut of `style_designer.css` is safe only after line 8845 (the layer's close) or at a later top-level `}`; a cut inside the layer leaves both halves unbalanced and the brace test fails.

## How does a designer part bring its own stylesheet?
- Its file in `includes/designer_parts/` adds `'styles' => array('assets/css/style_designer_<topic>.css')`; `pg_css_bundles()` builds `assets/css/style_designer_<part>.min.css` from them (`designer/designer-parts-on-demand.md`).
- `pg_designer_part_urls()` hands the stylesheet first; `_sdPartScript()` adds a `.css` address as a `<link>`, so the rules arrive before the part's scripts draw. The part `compoptions` is the first with `styles`.

## How does a test read the designer's rules?
- `pg_css_bundle_text('assets/css/style_designer.min.css')`, never `style_designer.css` by path: LF5 moved 25 tests to it, so a rule is found wherever its source is.

Related: docs/memory/core/css-bundles.md, docs/memory/core/panel-stylesheet-sources.md, docs/memory/designer/designer-parts-on-demand.md, docs/memory/workflow/large-files-proposal.md
