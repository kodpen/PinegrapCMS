---
name: bug-hunt-areas-designer-messages
description: Bug hunt of the visual editor's Messages node (2026-12-09): the alert boxes of a liveform's errors, notices and warnings, its looks and dismiss button; what was fixed, read clean and left
module: designer_messages
---

## Which area was it?
- The Messages node (slug `designer-messages`): `includes/fn/designer_messages.php`, the two places that print it (`_render_tree_node()` case `messages` in `includes/fn/designer.php`, the page-level placeholder in `get_page_content.php`), the canvas twin in `style_designer.src.js`, tests `tests/designer_messages_test.php` and `tests/designer_messages_settings_test.php`.
