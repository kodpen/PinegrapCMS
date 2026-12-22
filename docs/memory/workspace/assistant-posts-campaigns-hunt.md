---
name: assistant-posts-campaigns-hunt
description: Bug hunt of Pinegrap AI's post, campaign, contact group, task and note writes (PR #17551): what was fixed, what read clean, what is left for changes.php (#17558, #17559)
---

## What was fixed?
- After a post tool ran, `api_current_app()` stayed Pinegrap AI's key for the rest of a panel request or a job's run: a talk or a direct message read later in it was refused as for an API call, and a task made in it could be marked as the application's. `ws_ai_posts_route_run()` now takes it away (`api_current_app(false)`).
- A drafted article's title with "&" read "&amp;" in a heading that escapes its text, and only the first place that repeated the old title took the new one, which could be a picture's alternative text (`workspace-ai-post-pages.md`).
- An article over 20,000 characters was refused with "A text of this change is no longer on the template page"; it now gets its length.
- A picture field sent an address was left out in silence, so the answer could speak of a picture the draft lacks; it is refused with the reason.
- A document saved in a home whose body is a plain text area was stored with its HTML tags, shown as written (`workspace-ai-post-document-card.md`).

## What read clean?
- A draft post is never live: `complete` false always, the Status field's sent value dropped where an option does not publish; a drafted page never carries `publish`, and its address moves on when taken.
- Campaigns: rights as the screen and the API (the e-mail right, own campaigns below the manager role), checked again by the writer; a sent one is not written, also when it completes in between; tier 3 and ask_always, so no send without a person; the delete takes the same three tables as the screen's.
- Contact groups: rights, the unique name, the members that hold a delete back, the shared delete; fields not sent keep their value.
- Tasks: a new one asks `ws_can_post_channel()` and the assign right when applied; status, people, dates and labels go through `ws_task_update_check()`, so a binned task or one out of reach is refused; an empty date clears only when sent.
- Notes: edit access and the lock are asked when applied, a body changed since the proposal makes the card stale, the UPDATE is guarded by the revision, a version is kept.

## What was left?
- In changes.php, held by another step: a checklist item ticked or added on its own is refused as no change (#17558); a tick or a column approved late is not seen as out of date (#17559).
- `ws_change_check()` still has no case for campaign, contact_group and event_location (`pinegrap-ai-campaign-writes.md`), so what the writer refuses is refused only at the approval.
- A note changed by somebody between the model's read and its proposal is compared with the text at the proposal; the card shows the difference.

Tests: `tests/workspace_ai_posts_test.php`, `tests/workspace_ai_post_pages_test.php`.

Related: workspace-ai-post-tools.md, pinegrap-ai-campaign-writes.md, pinegrap-ai-workspace-writes.md, workspace-task-parts-assistants.md
