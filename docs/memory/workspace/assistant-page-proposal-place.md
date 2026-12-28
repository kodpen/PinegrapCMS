---
name: assistant-page-proposal-place
description: A page change asked for on a task or in a note: the page tools run there, the proposal stands in the asker's own talk, one link line leads to it; whose right, what ends it
---

## Can a page be changed from a task or a note?
- Yes, by Pinegrap AI and by Claude, for a full designer who has a talk with that assistant. The page tools of a channel (`read_page`, `page_set` ...) run there; `ask_page_design` is not given, as in a channel.
- A page tagged in the instruction or the note's line comes read with the request (`pg_design_ai_channel_brief()`).

## Where does the proposal stand?
- In the asker's own talk with that assistant, for a task too: a task's record changes stand on the task (`assistant-task-note-proposals.md`), a page's never. Its card is the talk's (`../designer/assistant-talk-page-design.md`), under "Asked on the task ..." or "Asked in the note ...".
- `design_proposals.channel_id` and `message_id` are that talk and line; a task's request keeps no `reply_message_id`, its line is found by the proposals (`ws_ai_pages_places()`).
- The run on the task and the note end with one line, "Proposals in the talk of ... with ...: 1". On a task only the asker gets it as a link. Neither names the page: who reads them may not read it, and both assistants are told to name none in the answer.
- The Studio's Assistant tab shows them too, read only, as waiting cards of their line, for the asker alone (`pg_design_ai_tab_extras()`); before #21142 it showed only those of a page's own request.
- A change of a page's record (its title) and of its design in one answer are two cards, each pressed on its own; "Apply all" leaves design cards out.

## Whose right is it, and when is it asked?
- When the tools are given and at Claude's `POST /design/pages/{id}/proposals` with the request's id (`ws_ai_page_propose_refusal()`, 403).
- At the answer: the asker still has the talk and still reads the task or the note (`ws_ai_page_place_refusal()`).
- At the press: the Studio's own Apply (`pg_design_ai_apply_to_page()`), in its words, for a right taken back, a page deleted, changed or open in the Studio, and a second press.
- The task or note deleted after the answer changes nothing: the card lies in the asker's talk.

## What if the place is lost before the answer?
- Pinegrap AI's answer goes without its proposals. Claude's are stored before it answers, so they are set aside (`dismissed`) and the answer ends "No proposal stands under this answer.": refusing the answer would refuse every later one too.

## Who may read the words behind a proposal?
- The words of a task, a note or a talk open in the Studio (`ai_proposal=`) for the asker alone (`pg_design_ai_linked_request()`); a public channel's for any designer, another channel's for who reads it (confirmed 1, 2026-12-26). The change itself stays open to every designer: `../designer/studio-assistant-calls.md`.

Code: `includes/workspace/assistant_page_proposals.php`, loaded by `ws_ai_cards_load()`. Tests: `tests/assistant_page_proposals_test.php`, `designer_ai_reach_test.php`.

Related: assistant-task-note-proposals.md, assistant-note-made-cards.md, assistant-windows-list.md, ../designer/assistant-talk-page-design.md
