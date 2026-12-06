---
name: quiet-hours-push-pending
description: Inside a person's quiet hours another push waking the device does not draw the held Workspace lines as banners (#13837): pg_panel_push_held() in the push pending list
---

## What is the rule?
- The push carries no text: on a wake the service worker reads the pending list from the push pending action (`pg_panel_push_pending()` in `includes/panel/notifications.php`).
- While `ws_quiet_hours_delay($user_id)` > 0 that list leaves out `action = 'workspace'` bell rows (`pg_panel_push_held()`, pure) and skips `ws_push_pending()` (sites without addressed bell rows). Panel rows (orders, forms) and panel chat are drawn as before.
- The held lines stay unread and are drawn by the wake queued for the range's end (`workspace-push-delay.md`). The bell and badge are unchanged (`quiet-hours.md`).

## What did it fix?
- #13837: inside quiet hours a new order, form or panel chat push woke the device and its banners showed the Workspace mention and task lines whose own push was being held.

## Tests?
- `tests/push_pending_quiet_hours_test.php`: the pure rule and the action asking the quiet range.
