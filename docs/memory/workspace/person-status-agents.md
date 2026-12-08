---
name: person-status-agents
description: A person's own status told to agents (PS3): the briefs' "People" block, the instructions' lines, status on the API person card and members, the line under an agent question
module: person_status
---

## Where is it built?
- `includes/workspace/person_status_brief.php` (loaded by `bootstrap.php`). Pure: `ws_brief_people_lines()`, `ws_brief_people_ids()`, `ws_brief_people_rules()`, `ws_agent_question_away_line()`. Tests: `tests/person_status_brief_test.php`.

## What is the "People" block?
- Who: the asker first, then the people the message names with `@` (users only, not departments), each once, at most `WS_BRIEF_PEOPLE_MAX` (6); only team members. A wake or an application's request tells no asker, only the named. A guest asker gets no block; before the status column (`ws_person_status_ready()`) no block at all.
- One English line each, inside the data block `people now` (a note is the person's text): name and `@username`, "who asked", status with its end in the person's zone ("until tomorrow 08:00", ", no end set") and note, local time and zone, quiet hours left (`ws_quiet_hours_delay()`) and their end, "away today" (today's leaves of the plan and the mail away range, as on the card), presence. An ended status reads as "no status".
- `ws_agent_brief()`: after the request, before the channel memory. `ws_ai_briefing()` (Pinegrap AI, Claude): after "People in the workspace" in the channel and the task branches, followed by the three rule lines, since an assistant reads no instructions; a note or a page request gets none.

## What did the instructions gain?
- `ws_agent_instructions_people_lines()`, before the never-list: read a person's line before naming them; someone out, sleeping, on leave or in quiet hours is asked once, with when an answer can be expected; ask where a note says they read; when no answer came, say why from the status and go on. `instructions_version` changed with it.

## Where does the API carry status?
- `status` (`WorkspacePersonStatusValue?`, built by `ws_api_person_status_value()`) on the person card (`GET /workspace/channels/{id}/members/{user_id}`) and on every `WorkspaceChannelMember` (members list and the members change answers). null with none or before the column.

## What is the line under an agent question?
- `away_line` on the agent question's map fields (`ws_agent_question_map_fields()`), drawn by `agentQuestionNode()` under the choices while the question is open. Set only when every asked person carries a status other than Available or is in quiet hours; a guest reader gets ''.
- Words: "Erdal Güral is sleeping; an answer is expected after 08:00." with the later of the status end and the quiet hours' end, in the reader's own zone (`user.timezone`, else the site's; before #14361 always the site's) ("tomorrow 08:00", a weekday, a date); a status with no end: "… is out." At most two people, then "and N more". It goes with the next refresh once one is back.
