---
name: workspace-change-form-complete
description: What an assistant's or application's proposed change (kind form) does when it marks a submitted form complete: the screen's own function, a missing required field, the e-mails, the revision, the Undo
---

## What happens when a proposed change marks a submission complete?
- The change completes the record through `pg_submitted_form_complete()` (`includes/fn/submitted_form_list_edit.php`), the function of the "Convert Complete" button and the list's Status.
