---
name: bug-hunt-areas-designer-messages
description: Bug hunt of the visual editor's Messages node (2026-12-09): the alert boxes of a liveform's errors, notices and warnings, its looks and dismiss button; what was fixed, read clean and left
---

## Which area was it?
- The Messages node (slug `designer-messages`): `includes/fn/designer_messages.php`, the two places that print it (`_render_tree_node()` case `messages` in `includes/fn/designer.php`, the page-level placeholder in `get_page_content.php`), the canvas twin in `style_designer.src.js`, tests `tests/designer_messages_test.php` and `tests/designer_messages_settings_test.php`.
- PR #14624.

## What was fixed?
- A field marked without a sentence of its own (change_password.php marks `new_password_verify` so) printed no box at all in the Messages node, so the form came back with no reason. `pg_messages_form_alerts()` shows the error box with its heading, as `liveform::output_errors()` does.
- The page-level placeholder printed the same error sentence twice when two fields failed in the same words (billing and shipping first name); the widget node already read it once. Both places now build their boxes with `pg_messages_form_alerts()`.
- A link inside a Filled box (a field link, "My Account") kept the theme's blue on the red or green fill and could hardly be read: the box sets `--bs-link-color-rgb` (and hover) to its text colour, white or black on yellow.
- An empty or non-string notice or warning line drew an empty paragraph; it is left out.

## What was read and found clean?
- Unknown `alertLook` values in props and in the placeholder (`[a-z]*` only, normalized to the standard look); the CSS class is escaped; the kind falls back to notice; messages go through `pg_defuse_page_message()` (region tags and placeholders stay text); the Line on the left look's `border-0` before `border-start` in Bootstrap's order, so the left line shows; Filled keeps the dark close button on yellow; dark mode uses Bootstrap's own alert and `text-bg-*` colours.

## What is left?
- `output_errors()` also prints `window.__pgFieldErrors` for the inline field feedback; the Messages node does not. Adding it is new behaviour, not a fault of the node.
- The node's notices carry no "Notice:" heading and its lines no `mb-0`, unlike `output_notices()`: kept, as a published page keeps its output (`designer/messages-node-settings.md`).
- The page-level placeholder only reads the session and never uses it up (the code's own rule); a widget's node uses its form's messages up.
