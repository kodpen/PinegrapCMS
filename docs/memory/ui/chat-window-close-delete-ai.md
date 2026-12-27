---
name: chat-window-close-delete-ai
description: Panel chat page: close/delete leave only on success, one closing line when two close at once, the closer's read cursor, image attachments as links; the AI Chat that is gone
---

## When do Close and Delete Conversation leave the conversation?
- Only when `chat_close` / `chat_delete` answer `status: success` (`leaveOnSuccess()` in `chat_backend.src.js`). A refusal (expired token, access denied, not found) keeps the view and alerts the server's message; a failed request alerts `STR.request_failed` (`lang('An error occurred.')`).
- Before, both returned to the list whatever the answer, so a refused close looked done.

## Why is a closed conversation not unread for the person who closed it?
- `pg_chat_close()` moves the closer's own read column (`initiator_last_read_id` or `target_last_read_id`, by side) onto the closing message, like a sender's on their own message. The other side still sees it as new. Before, the closer got an unread badge for their own close.

## What if two people close the same chat at once?
- `pg_chat_close()` flips the status with `WHERE status = 'open'` and writes the "Conversation closed." line only when its own update changed the row; the other request answers `closed: true` as for a chat already closed. Before, both wrote a closing line and the later `closed_by` won (chat requests hunt).

## How does an image attachment open?
- `attachmentNode()` wraps the preview in `<a href target=_blank rel=noopener>`; the image `alt` names the link. Before, it was an `<img>` with a click handler only, unreachable from the keyboard.

## Where is the AI Chat?
- Gone from the chat page and the Workspace. Owner (2026-12-27): "Panelin sohbet sayfasında ve Workspace'te çıkan AI Chat kaldırılsın". It was a search of the help pages for staff, drawn by a module of an outside vendor; a person asks Pinegrap AI or an assistant of their own instead.
- No text sends anybody to them: a site with neither has no entry there.
- With it went the page head's preload and its texts: the panel asks the vendor's host for nothing.
- The host stays in the script-src of `waf_csp_policy()`: it is the vendor's shared address and a site's own pages may use its search, so neither the policy nor the Security Scan, which reads its known hosts there (`waf/security-scan-stored-content.md`), changes for a running site.
- The removed chat's talks kept in the browser are cleared, by whatever panel page opens first (`output_control_panel_header_includes()`); no other key is touched.
- `CHAT_AI_PRELOAD`, `CHAT_AI_SCRIPT_URL` and `CHAT_AI_API_URL` in a site's `config.php` are read by nothing and break nothing.
- An old address, `workspace.php?chat=ai` or `conversations.php?chat=ai`, opens the screen as if it named no talk (`ws_chat_talk_asked()`, `pg_chat_frame_url()`).
- The site's database held nothing of it, so there was no schema step.

Tests: `tests/chat_close_delete_ai_test.php`, `tests/chat_ai_gone_test.php`. Several at once: docs/memory/ui/chat-select-many.md
