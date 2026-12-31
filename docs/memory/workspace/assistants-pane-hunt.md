---
name: assistants-pane-hunt
description: Bug hunt of the assistants pane, the permission window with its four stops and the row Do not touch (2026-12-31): what was fixed, what read clean, what was left
---

## What did the hunt of the assistants pane fix?
- Any drawer of Site Settings: what somebody else saved there while the window stood open was written over by the next save, even an unrelated one (`drawnFields()`, `ui/settings-late-fields-save-path.md`).
- Do not touch: of two people changing the list at once, the second save dropped the first one's record, also on the page without the settings window (`workspace-flows-assist-do-not-touch.md`).
- Do not touch: the 201st record was dropped while the save said saved. It is refused now.
- Permission window: a stop moved in a window shut with its X was not written by the pane's Save, which said saved. It is written now.
- Permission window: the locked fourth stop of a paused assistant said "This is always asked first". It says that the assistant is not switched on.
- The search field of a drawer that scrolls: opening it scrolled the whole settings dialog out of sight (`pg_fields.js`).
- An agent's drawer shut with its X: the pane's Save said saved and the agent was unchanged. It is written now (`workspace/agent-window-save.md`).

## What read clean?
- The stops: what each writes, a manager on an application above theirs (looks only), a refused save (choices kept), two people in one window, the page after a save.
- Rows and window with no assistant, seven assistants, a 100 letter name, a paused one and one whose application is off; 1,440 and 390 px, light and dark.
- "Do not touch" where a change is made: the gate asks it for the record of the change, one by one in bulk work and again when the job applies.
- An MCP server's alias has only that server's tools and proposes no change of the site.

## What was left?
- On the page without the settings window the other fields of the pane still take the last save.
- Not tried: a real assistant's run (the sandbox reaches no model), the Site keeper's own row.

Related: docs/memory/ui/settings-assistants-permission-window.md, docs/memory/workspace/workspace-flows-assist-do-not-touch.md
