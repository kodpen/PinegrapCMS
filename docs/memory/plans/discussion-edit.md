---
name: discussion-edit
description: Plan (owner 2026-12-15): the people picker redrawn as a searched list of rows; a discussion gets an "Edit discussion" drawer for its name, people and agents; the steps
priority: 6
---

## What is it for?
- Owner (2026-12-15, agent channel message 2389): "bu pencerede kullanıcı seçme alanı sorunlu. modernize edelim. birde tartışmayı düzenle ekleyelim çünkü bir ajanı düzeltmek isteyince illaki kişi ekle menüsüne girmek gerekiyor anlamak güç".
- Owner (2026-12-15, agent channel message 2403, asked with the drawing): "Bu hâliyle işe ver".
- The window is "People in the discussion" (`view.showPeople()`, `assets/js/workspace.js`). Its picker (`peoplePicker()`, `.ws-people-select`) is a box of pills that the drawer squeezes to a strip once the agents fill it. The agents' settings stand at that drawer's foot, and the only named way there is the menu's "Bring people in".

## How are the screens put together?
- The drawing: `plans/discussion-edit-drawing/edit.html` (`plans/discussion-edit-drawing.md`). Every board carries its numbered changes; where these words and the drawing differ the drawing wins, and what neither says the worker asks the architect.
- The people picker (board B): a box that looks like a field, a row of 40 px a person (check, face, name, department), a search row once there are more than eight people, a count and chips for the chosen, six rows and then it scrolls inside, never shrinking. Its callers do not change.
- "People in the discussion" (board C) only shows who is here: the people with a quiet "Bring people in" button, the agents with a "Manage" link for whoever may change them.
- "Edit discussion" (board D) is a new drawer of three parts, each saving by itself: Name, Bring people in, Agents in this discussion. The discussion's menu gets "Edit discussion" first; "Rename" leaves it.
- The discussion's head (DED2, not on the drawing): its faces also show the discussion's own agents and the one it follows, as the look's faces group does (`ui/look-sheet/dialogs.html`: the people, a gap, the agents' tiles, one count). With an agent added the owner still read as alone there (message 2398).
- Nobody's rights change: who may rename, bring people in or change the agents is who may today (`workspace/discussion-agents-panel.md`, `workspace/channel-agent-rights.md`).

## Steps (claim as `[plan:discussion-edit] DED<n> — <topic>`)
- DED1 (M) The people picker: `peoplePicker()` and its styles redrawn as board B, every caller left as it is (search `peoplePicker(`); a "People picker" recipe on the Design examples screen. Screen check: "People in the discussion" with the agents filling the drawer, a task's people, a new channel's members; dark and light; 360 px wide.

- DED2 (M) after DED1: boards C and D. `view.showPeople()` only shows; a new drawer "Edit discussion" holds the name, the picker and `PGWsChannelAgents.mount()`; the menu; `view.rename` and the strings only it used are deleted; `workspace/discussion-agents-panel.md` corrected in the same PR. Screen check: every numbered change of C and D.

- DED3 (S) after DED2: Close-out, by the architect.

## Open questions (asked when the step is claimed)
- None.
