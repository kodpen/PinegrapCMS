---
name: assistant-feedback-draft
description: "Feedback to Kodpen": draft_feedback puts an editable Send feedback draft under an answer of a person's talk; only the person's press sends it, through feedback_send
---

## What is it?
- `draft_feedback` (`includes/workspace/ai_feedback.php`) keeps a draft in the request's work file; its card stands under the answer. The tool sends nothing: the card's "Send feedback" posts the panel action `feedback_send` (`platform/send-feedback.md`).
