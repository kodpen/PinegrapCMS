---
name: site-chat-operator-gone
description: No chat bubble while the person chosen under "Who answers visitors" is deleted or disabled (#18268): the one check, what an open chat does, what Site Settings says
module: communication_settings_fold
---

## When does a visitor see the bubble?
- While Chat and "Chat bubble on the site" are on and the person under "Who answers visitors" can answer: chosen, not deleted, not disabled. `pg_chat_operator_state()` (`chat.php`) is the one check: '' can answer, else `none`, `deleted`, `disabled`.
- `pg_chat_site_enabled()` asks it for the bubble, the site actions and the dashboard's Site chat card; Site Settings › Communication asks it for its line and warning.
- Before, only the id was read: with a deleted person the bubble was drawn and the first message refused, with a disabled one the chat was opened for an account that cannot sign in.
- Cost on a page view: one read of that person's row, only for a signed-out visitor while both switches are on and somebody is chosen; kept for the request. Members' chat asks nothing: it goes to no single person.

## What does a chat already open do?
- It goes on: the bubble stays for that visitor, and polling, messages and files pass (`pg_chat_site_continues()`), since an administrator (role 0) reads and answers every site chat. The person shows as offline.
- A poll always passes while the switches are on, so the page learns that the chat was closed or deleted. Once it is closed, a new one is refused with "Chat is not available right now."
- The same holds when nobody is chosen any more.

## What does Site Settings say?
- The row "Chat on the site": "The chosen operator's account is deleted (or disabled): visitors cannot start a chat", amber "No one answers", opened first.
- Under the field, a warning with what to do: choose someone else, or enable the account again.

## What was left?
- A chat stays addressed to the person it was opened with; choosing somebody else does not move it.
- A person moved to the User role keeps answering: the role is asked only by the settings list.

Tests: `tests/chat_site_operator_gone_test.php`, `tests/settings_communication_fold_test.php`.

Related: docs/memory/ui/settings-communication.md, docs/memory/workspace/chat-requests-hunt.md, docs/memory/ui/dashboard-v2-chats-card.md
