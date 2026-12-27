---
name: assistant-request-person-words
description: A request is judged by the words the person wrote, without the line the Assistant column writes behind them (ws_talk_person_words()); which rules read it so, the report screen's own tool group
---

## Which text decides what a request gets?
- What the person wrote: `ws_talk_person_words($text)` (`includes/workspace/assistant_talk_screen.php`) leaves out the screen's line, "(Orders · Period: This month)". Every rule that judges a request by its words reads it so; the model is still sent the text whole (#21920).
- The symptom before: "thanks" written on the Orders screen brought up to ten tools, any question on the Tasks screen counted as one that asks for a task, and no question behind which a line stood counted as a question, so each was given `propose_change`.
- A new rule that judges the words calls it too, or takes `$state['request']`, which is stored without the line.

## Which rules read it?
- The tool groups (`ws_ai_tool_groups_called()`), a request that only asks (`ws_ai_only_asks()`) and with it the groups kept from earlier lines, a request for a task (`ws_ai_asks_for_task()`), the answer's language, a request for a voice message (`ws_voice_asked_for()`, `ws_voice_message_told()`), and in `ws_ai_briefing()` the 3D drawing named, its nearest examples and the messages whose pictures are named.
- Not needed: the words that let an assistant pin, post or delete in a channel (`ws_ai_channel_asked()`), as those tools are never given in a talk and only a talk's line carries a screen.

## May a screen bring tools of its own?
- By a rule on the line's place, never by the words of its line: `ws_talk_screen_groups()` gives the `report` group on a report screen, since the brief's screen block names that report. A list needs none, `search_records` is always given.
- An open canvas that holds a 3D drawing brings `drawing3d` (`ws_ai_tools_offered()`).

## How is the line known?
- After the screen's name each part reads "Label: Value" (`ws_talk_screen_line_parts()`). It is found at the end of every line of the text and before a recording's words. A person's own brackets are theirs.
- A line cut at 300 characters is known by its "…" and its length; the cut part is left out, so the screen block keeps the filters before it.
- A name alone ("(404 Log)", a report or an empty list with no filter) is known by the place: `ws_talk_person_words($text, $tag)` leaves out a last bracket that is exactly the name in `ws_talk_screen_line_name()`, in English or the site's language. A changed heading is changed there too; the test compares them. `ws_talk_rows_words()` reads earlier lines, each by its own place.
- Left: a name alone on Products, Contacts, Users, Pages (named by their filter) and the tax report, and a cut that falls inside a filter value's own brackets, still count as the person's words.

## Tests?
- `tests/workspace_request_person_words_test.php`: thanks, questions and changes, each with none and with five lines.

Related: assistant-screen-block.md, assistant-change-tool-whatever-the-verb.md, ai-answer-language.md
