---
name: messages-node-settings
description: The Messages node: look, dismiss button, class and style; the placeholder a page body keeps and its three forms; PHP and JS twins, the canvas sample error (CB5, #9723, #22508)
module: designer_messages
---

## What can a user change on a Messages node?
- Since #9723 (plan step CB5): Alert look (Standard, Line on the left, Filled, Compact) and Dismiss button, in the node's settings panel, beside its CSS class.
- In a widget the node's own style (colour, spacing, font) goes on every box after the look's own, through `$settings['style']` from `_compose_inline_css()` (#22480). The page-level placeholder carries neither the class nor the style: an open `bug` issue.
- Line on the left adds `border-0 border-start border-4 border-<colour>`; Filled `text-bg-<colour>` (and `btn-close-white` on red and green, and links in the box's text colour through `--bs-link-color-rgb`, #14624); Compact `py-2 small`. The colour follows the kind: error danger, notice success, warning warning.
- Dismiss button shows the close button every box always carried hidden (`style="display:none;"`).

## Does a published page change?
- Not by the settings: with neither, the boxes are the standard alert (`tests/designer_messages_settings_test.php`). The last line of a box carries `mb-0` (`pg_messages_last_line()`): without it the paragraph's bottom margin was an empty strip under the text (#20198). A stored node without the props reads as the defaults.

## Where is the markup written?
- `pg_messages_form_alerts($lf_data, $settings, $extra_class)` builds one liveform index's boxes: errors, notices, warnings; a field marked without a sentence still shows the error heading; one sentence is read once (#14624).
- Each box is `pg_messages_alert_html($kind, $lines_html, $settings, $extra_class)` in `includes/fn/designer_messages.php`, for both paths: a widget's node (`_render_tree_node()`, case `messages`, settings from `pg_messages_settings($props)`) and the page-level placeholder (`get_page_content.php`).
- The node's style (Style tab, sizing, font: `_compose_inline_css()`) rides in the settings as `style` and is escaped in `pg_messages_alert_html()`, for both paths.

## What does a saved page body keep?
- The messages depend on the request, so the body keeps a placeholder, written by `pg_messages_marker()` while `generate_style_code_from_tree()` writes the page (JS twin: `toHTML()` of the `messages` entry, for the HTML view).
- `<!--pg-messages-placeholder-->` with nothing set, `:<look>:<0|1>` with a setting, `:<look>:<0|1>:<base64 of JSON {class, style}>` with a class or a style. All three are read (`pg_messages_marker_settings()`); what cannot be read is the plain alert.
- The first placeholder of a page is filled with what the widgets left, the others removed. An e-mail, the editor's Preview, the SEO pass and the search index get none.
- Symptom before #22508: the server drew the node at save time. The visitor's messages never showed at page level, and a notice pending in the editor's own session was stored in the page for every visitor. A page saved before keeps that body until it is saved again or drawn by "Save and rebuild page HTML" (`page-html-rebuild.md`).
- Each message is shown once, and a classic form region does not repeat it: `page-messages-shown-once.md`.

## What does the canvas draw?
- A true error box in the node's look: the heading "An error occurred:" and a sample line, the close button when it is on (no `data-bs-dismiss` on the canvas, so a click never removes the node). It replaced the dashed "PHP Messages" box.
- JS twin: the `messages` entry of `CONTENT` in `style_designer.src.js` (`looks`, `look()`, `alertClass()`); its panel rows sit in `propsContent()`. A new look goes into both sides and the test.

## What stayed closed?
- The messages themselves (per request) and the heading text; no tree is stored for the node.

Related: docs/memory/designer/system-widget-render-rules.md, docs/memory/designer/canvas-closed-blocks-content.md
