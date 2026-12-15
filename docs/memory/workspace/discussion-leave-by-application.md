---
name: discussion-leave-by-application
description: Who may leave a Workspace discussion over the API: an application key as well as a device session, by POST /workspace/threads/{id}/leave or the member route
---

## Who may leave a discussion over the API?
- Anybody the member route lets leave: a team devices session, an OAuth connection and an application key, each for the owner of the application. `ws_api_threads_leave()` no longer calls `ws_api_person_only()`.
- Owner (2026-12-15): an application may leave a discussion. Before, `DELETE /workspace/channels/{id}/members/{user_id}` (and its POST twins) with the owner's own id let a key leave, while `POST /workspace/threads/{id}/leave` refused it with 403; both doors now take the same callers.
- The route stays `'mcp' => false`; an MCP client still leaves through the member route's tool.

## Does the last one out conclude it by either door?
- Yes: both end in `ws_channel_leave()`, which concludes a discussion nobody is left in (`ws_thread_conclude_left()`, #15474).

## Is joining open to a key too?
- No: `ws_api_threads_join()` keeps `ws_api_person_only()`, refusing a key with "Only the person, signed in on a device, can join a discussion; an application cannot do it for them." (`test_ws_api_thread_leave_is_open_to_an_application`).
