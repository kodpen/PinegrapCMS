---
name: studio-assistant-attachment-refused
description: What the Studio's Assistant tab says when an attached file or folder cannot be used any more: Send from the box, "Go on" / "Start again" of a stopped request, a file just chosen (#17401)
module: designer_ai_attach
---

## What does the person read when an attachment is refused?
- `pg_design_ai_attach_gone_text()`, by the place the attachment comes from; the same for a file, a folder, a binned one and one the person may no longer open.
- Send from the box: "An attached file or folder cannot be used any more. Take it out of the box and choose it again."
- "Go on" and "Start again" (`pg_design_ai_attach_place()` is `request`: no chips of their own): "A file or folder this request carried cannot be used any more. Write the request again in the box and attach what it needs there." Both send no chips, so a chip put in the box does not reach them; the way on is Send.
- A file or folder just chosen or uploaded (`ai_attach_check`): "This file or folder cannot be attached. Choose another one."
- Why (#17401): the box's sentence stood in all three places, with an empty box and nothing to take out.

Tests: `tests/designer_ai_attach_test.php`. Related: studio-assistant-attachments.md, designer-assistant-overview.md
