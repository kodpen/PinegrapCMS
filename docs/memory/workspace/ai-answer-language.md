---
name: ai-answer-language
description: The language an assistant answers in: the person's last request, read by ai_request_language.php and named last to the model; the panel's language only for a job with no person's words
---

## Which language does an assistant answer in?
- The language of the person's last request, whatever the panel's language and the earlier lines of the talk are (#21754, PR #21765).
- The symptom before: with the panel in Turkish, English questions were answered in Turkish. `ws_ai_request_language()` read a text as Turkish when it held one Turkish letter and gave the panel's language to all others; the system text said "on this site usually Turkish".

## Who tells the language?
- `includes/workspace/ai_request_language.php`, loaded by `ws_ai_request_language($text, $message)` (ai.php). A check on words and Turkish endings, no call to a provider, under 1 ms for a long text (its first 2,000 characters are read).
- The screen's line the Assistant column writes behind the words ("(Orders · Period: …)", in the panel's language) does not count: `ws_request_language_words()` leaves it out first with `ws_talk_person_words()`, so every caller passes it (#21895). Before, an English question on the Orders screen was in doubt and answered in Turkish. How the line is known and what is left: `assistant-request-person-words.md`.
- The site's own texts sent as the message do not count either: the buttons "Go on" and "Fix what is found", and "3 notes on the canvas" (`ws_request_language_site_text_out()`, the request's language and English).
- What does not count: tags and the record name before them, "@ai" written by hand, links, addresses, code, file names, a title in capitals, quoted text, lines that start with `>`.
- It says "Turkish" or "English" only when one has twice the other's words; else "the language of the request". Lines in two languages (an order over a pasted text) are in doubt. A request that names a language gets "the language of the request, or the one it asks for".
- `$message` true and no words (a tag, a picture): "the language the person last wrote in". False and no words (a daily summary, a job): the panel's language. A flow's AI box keeps the site's (`flow-ai-box-hunt.md`).

## Where does the model read it?
- "Answer in …" at the end of the first message, for Pinegrap AI, model assistants, Claude, applications and MCP agents alike.
- Under the last tool answer of each step: "Write to the person in …, in your own words." (`ws_request_language_remind()`), as the tools' sentences are the site's English and what stands last is followed best. It is stored with the answer, so the next step sends the same bytes and the prompt cache holds.
- In the message that asks for the final answer without tools (`ws_ai_final()`).
- Never in the system text: that is the same for every request (`ai-request-stable-start.md`).
- The language stands in the stored state as `language`. A state without it (a flow job, the daily digest, a request begun before the update) gets no reminder.

## Which text must a new caller pass?
- The person's own words, not the text composed for the model: labels, a quoted answer or "No instruction: work from the task itself." are the site's. `ws_agent_brief()` and `ws_mcp_agent_run()` keep them as `$said`.
- A line taken into a running request sets `$state['language']` anew (`ws_talk_added_tell()`, #22070): the reminders, the final answer and the line's short answer are in that line's language. Before, an English line in a Turkish request was answered in Turkish.

## Which languages is an assistant's job told?
- Two (`ws_assist_brief()`, #22931): texts for visitors in the site's language (`ws_ai_site_language_name()`), its answer and the reasons of its proposals in the panel's. Before, the panel's was told as the site's.
