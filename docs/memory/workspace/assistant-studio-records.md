---
name: assistant-studio-records
description: Records read and proposed from the Page Design Studio's Assistant tab: the tools load_tools brings there, what each list costs, where a record's card stands, which button does what
---

## Can the Studio's assistant read and change records?
- Yes, Pinegrap AI and Claude (#21142): it reads what a talk reads (records, tasks, files, e-mails, messages, module and site records, flow runs, what waits, posts, screens) and proposes tasks, changes, scheduled actions, flows and a message to Kodpen.
- Pinegrap AI gets the tools of the same request as if asked in the talk (`ws_ai_studio_as_talk()`), less what the window lacks (`assistant-windows-list.md`); they run as in the talk, with the same gates and the card "Permission needed".

## When does a step carry these tools?
- Only after `load_tools`, never by the request's words. Its line names them by group, the Studio's own `read_3d_guide` and `draw_3d` among them; `ws_ai_studio_groups()` adds groups for the tools a talk always has (records, older pictures, feedback). "change" and "task" bring "records" with them.
- Its answer also tells the time and, with "task", the people: the Studio's first message holds neither.
- Measured on a sandbox with every permission (2026-12-25, 2.2 characters a token): a page request 32 tools, 12,700 tokens before; 33 tools, 13,600 now. With "records" loaded 15,800. With "change" 47,500, of which `propose_change` alone is 27,500, as in a talk.

## Where does a record's card stand?
- Under the answer's line of the person's talk (`ws_ai_changes.message_id`), so the panel and the Workspace show it too. A proposed task is a new record of the kind task.
- In the tab under the request's card, never in it: the design's Apply writes no record and a record's Apply no page. It is the talk's own card (`pg_assistant_cards.js`, in the part `ai`), decided by `assistant_talk_decide` with the presser's rights.
- "Apply all" there leaves page changes out. A record, a flow opened from a card and a screen linked in the answer open in a new tab: the Studio may hold unsaved work.
- Another designer who opens the request through a proposal gets no record card: `pg_design_ai_tab_records()` answers the asker alone.

## What if the answer has no place?
- Stopped or answered meanwhile: nothing is kept. The line cannot be written: the answer says "No proposal stands under this answer." (`ws_ai_studio_answer()`).
- An open tab reads the answer once its cards are stored (`ws_talk_job_settling()`).

## What is still owed in the Studio?
- Canvas, video, document, voice and live page. "Read my plans" too: its switch and its sign stand in the talk's other windows. A Studio request that was told answers made from plans is marked, so their words are not proposed into a channel (`ws_ai_own_plans_keep()`).

Code: `includes/workspace/assistant_studio_records.php`, `includes/fn/designer_ai_talk.php`. Tests: `tests/assistant_studio_records_test.php`, `assistant_windows_test.php`.

Related: assistant-windows-list.md, assistant-page-proposal-place.md, workspace-ai-step-size.md, ../designer/assistant-page-conversation.md
