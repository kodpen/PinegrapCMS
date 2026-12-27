---
name: designer-preview-root-and-path
description: The Studio's Preview draws a shared component whose tree starts with a root node, and fills {path} and {software_directory} where the page does; who else reads that markup
module: designer
---

## What was missing in the Preview?
- (#22062, PR #22066) Every shared component whose tree starts with a `root` node: the catalog of a shop page, the whole frame of a classic style (home-1 was an empty page). The canvas and the site drew it.
- (#22063, same PR) `{path}` and `{software_directory}` in the stylesheet rows, the inline code and the markup: the browser asked for `/%7Bpath%7D…`. Only linked scripts were filled.

## What does a root node print now?
- `_sdEmitNode()` without a sink (`generateHTML()`) prints its children, no wrapper, as `_render_tree_node()` does. The code view passes `sink.full` and prints what it printed.
- A system widget inside gets its `<!--pg-sw-preview:ID-->` marker, so `preview_widgets` is asked for it.
- With the markers off (the SEO check's fallback markup, Compare, the style guide) a system widget whose tree starts with a root still prints nothing: its tree holds sample texts, not what the page prints.
- A `loop_area` prints only for the code view.

## Where are the addresses filled?
- `_sdPreviewDocHtml()` calls `_sdSitePath()`, the canvas's helper, on the whole text twice: on the markup before its root-relative addresses get the site's host, and on the finished document before the Preview's own scripts go in. So a new kind of row needs no fill of its own. The page fills last in the same way (`get_page_content.php`).
- The `raw` markup keeps the placeholders.

## Why did a CSS rule with a dollar sign break the Preview?
- (#22117) `String.replace()` reads `$'`, `$&`, `` $` `` and `$$` in a replacement text: `content:'$'` wrote the page's body into the style block. Text a design, a page or a person holds goes into `.replace()` as a function, `function () { return text; }`, here and in every panel script.

## Who else reads this markup?
- The live refresh, "Preview as" with "Check all cases", the Prototype view's pictures and the check of an assistant's proposal (`previewDoc()`) are built by the same two functions and changed with them.
- Compare's markup, the style guide's component cards, the cleanup window's "Show" and the SEO check's fallback now hold such components too. Those are not filled: they are not made by `_sdPreviewDocHtml()`.
- "Preview on a phone" is not: it shows saved drafts drawn by the server.

## Tests?
- `tests/designer_preview_root_and_path_test.php`: root, nested, placed twice, missing, a loop, the marker, the code view's text and ranges, the rows and the markup filled. Tried in Chromium on a shop page and on home-1 and user-login, 1440 and 390 px.

Related: docs/memory/designer/design-asset-path-placeholders.md, docs/memory/designer/designer-live-preview.md, docs/memory/designer/shared-component-model.md
