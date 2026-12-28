---
name: workspace-ai-answer-mention
description: The asker's mention in front of an assistant's channel answer, put once: the model's own leading mentions of the asker, as a tag or as "@name", are taken off (#17156, #22193)
---

## Where is the asker mentioned?
- Before a channel answer, a reason for giving up and an application's proposals: Pinegrap AI and a model assistant (`ws_ai_deliver()`, `ws_ai_finish_fail()`), Claude (`api_claude.php`), an application's agent (`ws_agent_answer_text()`), `api_proposals.php`, `api_canvas.php`. A talk's answer, the daily summary and an agent's answer to another agent have none.
- All of them ask `ws_answer_mentioned()` (`includes/workspace/answer_mention.php`, required where it is used).

## What does the model's text lose?
- Every mention of the asker it begins with: `<@user:ID>`, or `@` and their user name or name, any letter case (the Turkish i and ı alike), followed by a space, a comma or a colon. Then the site puts one tag.
- Why: the model sometimes opened with the asker's name or tag although the system text says not to, and the answer showed "@admin @admin …".
- Another person's mention stays. A mention of the asker further in stays, and as a tag it is the mention: none is put in front.
- A mention with a suffix ("<@user:4>'in siparişi") is part of the sentence and stays.

## Where is it tested?
- `tests/workspace_answer_mention_test.php`.
