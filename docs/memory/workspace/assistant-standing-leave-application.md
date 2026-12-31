---
name: assistant-standing-leave-application
description: What an assistant may do "Without asking" for the whole site is taken back when it works through another application: which saves do it, what stays, what the message says
module: assistant_panel_context
---

## Does "Without asking" move with an assistant to another application?
- No. It was chosen for the assistant with the permissions of that application, so another application takes the site's permission back, whether the new one holds the write permission or not. "Without asking" is chosen again in its permission window.
- What people and channels allowed themselves stays, and so does the site's permission of an assistant left on the old application.
- A save that leaves the application as it was takes nothing back and says nothing.

## Which saves are these?
- Every one that writes which application an assistant works through: Pinegrap AI's and Claude's connection, their "Create key", an agent's drawer, and a connected server that starts or stops answering its messages itself.
- Pinegrap AI's change takes its connected servers' permissions along: they work through its application (`ws_standing_site_app()`).
- Such a function reads `ws_standing_site_apps()` before it writes and hands it to `ws_standing_site_moved()` after; that compares what is stored, so a write that failed takes nothing back. A new one is named in the test, which finds every statement that writes the choice.
- Claude's page on Connections passes the stored application on, so it changes none. The device switch and Application Access write what an application may do, not who uses it (`ws_standing_site_follow()`).
- A permission window sent in the same save as another application is not written, and the save says that another application is chosen.

## What does the person see?
- One sentence with the message of the save, naming the assistants, and the Site Log's line of a permission taken back.

Test: `tests/assistant_standing_leave_test.php`.

Related: docs/memory/workspace/assistant-standing-leave.md, docs/memory/ui/settings-assistants-permission-window.md
