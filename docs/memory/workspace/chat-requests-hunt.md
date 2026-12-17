---
name: chat-requests-hunt
description: Bug hunt of site chat requests (2026-12-17): a visitor's new chats limited per address, one closing line when two staff close at once, what was read clean, what was left
module: chat_requests
---

## What was fixed?
- New site chats per address: `pg_chat_site_send()` asks `pg_chat_site_new_throttled()` before it writes a new chat for a signed-out visitor. `waf_rate` scope `chat_site_new`, `PG_CHAT_SITE_NEW_LIMIT` 10 per `PG_CHAT_SITE_NEW_WINDOW` (an hour) per `waf_ip_subject()`; an address `waf_ip_is_counted()` refuses is not counted; logged as `rate-chat-site-new`. Refusal: "Too many chats were started from your connection. Please try again later."
- Why: the session limit (`pg_chat_site_rate_limited()`: 1 s apart, 20 in 2 minutes) and the captcha state live in the session; dropping the cookie gave a fresh allowance, and every new chat rang the operator (bell, and a mail while nobody is online). Messages to a chat already open and members are not counted.
- Close: two staff closing one chat at once wrote two "Conversation closed." lines; now one (`ui/chat-window-close-delete-ai.md`).
- Tests: `tests/chat_site_new_limit_test.php`, `tests/chat_close_delete_ai_test.php`.

## What read clean?
- `includes/fn/chat_requests.php` ("Make a support request", `workspace/support-chat-request.md`): rights (`pg_chat_request_allowed()`, checked again in both actions), CSRF through `api.php`, `lang()`, a second click and two staff at once found as the same request by Message-ID.
- Escaping: the panel window (`chat_backend.src.js`) and the site bubble (`chat_site.src.js`) set names, addresses, page and messages with `textContent`; the operator's bell title is escaped by `pg_notification_display()`.
- Site actions: token on every action but bootstrap, ownership by session id or account (`pg_chat_site_own_conversation()`), a closed chat never reopened by the visitor (a new message starts a new chat), attachments only into an open own chat.

## What was left?
- An open site chat nobody closes stays open until the Privacy centre's "Site chats" rule deletes it (`core/privacy-rule-site-chats.md`); closing idle chats by itself would be a product decision.
- The offline bell and mail go to the chosen operator only, not to role-0 administrators who also read site chats: as built, no fault named.
