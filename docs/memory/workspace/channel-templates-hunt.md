---
name: channel-templates-hunt
description: Bug hunt of channel templates (2026-12-15): a channel saved as a template splits each task's checklist out of its description with the renderer's code-fence rule
---

## How does a template take a task's checklist?
- Save as template on a channel (`ws_template_from_channel()`) splits each open task's description with `ws_template_split_checklist()`: the `- [ ]` / `- [x]` lines become the template task's checklist, the rest its text.
- A block of code opens and closes as the message renderer reads it (`ws_code_fence_open()` / `ws_code_fence_close()` in `render.php`), the rule `ws_checklist_items()` counts a task's items by.

## What was fixed?
- Before, any line starting with three backticks opened a block: a line beginning with inline code (```` ```npm ci``` first ````) or a fence with words after a language that is no hesap block hid every item below it, so the template's task had an empty checklist and the items stood in its text, while the task itself counted them. Test: `tests/workspace_templates_test.php`.

## What read clean?
- `ws_template_task_description()` (items back as `- [ ]` lines), `ws_template_days_until()` (dates across the change of the clocks), the checklist parsers of `render.php`, `share_links_text.php`, `task_work.php` (adding an item) and `interact.php`, which all skip code blocks by the same rule.
