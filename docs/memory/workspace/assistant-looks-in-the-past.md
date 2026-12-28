---
name: assistant-looks-in-the-past
description: An assistant finds what was said in the person's earlier conversations: search_past_talks, Claude's /talk/past, when it is offered, of which conversations it gives a word, the marks it takes over
---

## What is it?
- `ws_past_look()` (`includes/workspace/assistant_past.php`): lines of the asker's put-away conversations by words, by days or both; the 10 newest, 3 of one conversation at most, each with its conversation's name and day, cut at 300 characters.
- Pinegrap AI and a model assistant: the tool `search_past_talks`. Claude: `GET /workspace/claude/requests/{id}/talk/past` (its key alone, not MCP), named in its brief where it is offered.

## When is it offered?
- For an open request asked in the person's own talk whose own line speaks of something said before (`ws_past_called()`, Turkish and English; a time alone, "last month's orders", does not). Architect (2026-12-27): so a talk never reaches into the past by itself. `load_tools` does not bring it; the look asks the same again.
- Where it is not offered and the talk has earlier conversations, the brief says never to offer a look (a "yes" does not open it) and how the person asks: a new line that asks what the two said about it before (`ws_past_told()`). Described, not quoted: a model copies an English sentence into a Turkish answer.
- Never for a channel's request, "Remember" or not, a job, a note or the digest.
- `ws_past_on()` is the one place the person's switch is asked: `ws_profiles.assistant_past` (step 11.0.447), on for everybody at the start, off when the read fails or before the column is there. Asked again at the look.
- The switch "Look in my past conversations" stands in the "…" menu of the Assistant column, for every assistant (`ws_past_view()`, api.php `assistant_talk_past`; drawn by `pg_assistant_plans.js`).

## What is the assistant told where it is offered?
- Pinegrap AI and a model assistant: "we" may be the two of them, so look with `search_past_talks` too before answering, and without that look never say that nothing was said. With the tool's description alone "What did we say about G-17?" got a channel search and "no record" (#22344). Claude: its route.

## The switch is off and the person asks what was said before?
- The request is told that the earlier conversations were not looked at because the switch is off, and where it is switched on (`ws_past_told()`). Told nothing, it answered that nothing had been said (#22261).
- Only for a line `ws_past_called()` finds, and whether or not there are earlier conversations: the line says nothing of them.
- The switch is named by its label in the panel's language, as the menu shows it. A failed read and a missing column are not "off" (`ws_past_switch()` gives null): nothing is claimed then.

## Of which conversations?
- Architect (2026-12-27): where "Continue with" would ask before this assistant gets a conversation, no word of it is given. Both ask `ws_talk_continue_ask()`.
- Of those the assistant hears how many match and with whom (`with_others`), no name and no word, and may point to "Continue with".
- The conversation of now is not in it (`read_talk`); deleted and hidden lines never are. A tag reads as the person may see it today.

## What does the request take over?
- The marks of `ws_ai_own_marks()` of a conversation it was given a line of: a private plan or the own memory was read there. So what holds such words back (a channel, a text for visitors, "Continue with") holds for this request.
- Architect (2026-12-27): where that cannot be told any more it counts as read: a request that ran and whose work file is gone.

## Is there another road?
- No. `search_messages` reads of the asker's talks only the conversation of now of the talk it was asked in (`ws_search_ai_talks_sql()`). A reply's parent line keeps to the talk's floor. Claude's `/workspace/search` answers for no talk.
- `tests/assistant_past_test.php` names every caller of `ws_past_*`.

Related: workspace/assistant-conversation-continued.md, workspace/assistant-talk-told.md
