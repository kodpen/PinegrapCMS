---
name: workspace-ai-answer-mention
description: The asker's mention in front of Pinegrap AI's channel answer, and why a leading plain "@name" of the asker is dropped (#17156)
---

## Where is the asker mentioned?
- `ws_ai_deliver()` (`includes/workspace/ai.php`) puts `<@user:ID>` of the asker before a channel answer unless the answer holds that tag. A talk's answer has no mention.

## Why is a plain "@name" dropped?
- The model sometimes opened with the asker's name as text ("@admin"); the tag was not found and the answer showed "@admin @admin …" (dev, 2026-12-20).
- `ws_ai_drop_asker_name()` drops a leading `@` + the asker's user name or name, any case, followed by a space, a comma or a colon and more words. Someone else's name, a tag and a name further in stay.
- The system text says the answer is posted under the asker's mention, so it never opens with their name.

## Where is it tested?
- `tests/workspace_ai_allowance_test.php` (`test_workspace_ai_mention_*`).
