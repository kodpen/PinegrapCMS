---
name: workspace-voice-own-talk
description: A voice message in a person's own talk with an assistant: when it is offered, how "asked in so many words" is judged, what goes to the speech service, where the player stands
---

## May an assistant send a voice message in a person's own talk?
- Owner (2026-12-26): yes, only when that person asks for one in so many words.
- Every other channel that keeps its recordings on the site (a private one without the switch, a direct message, a guest room) stays closed, and the tool is not offered there.
- Symptom before: `send_voice_message` was offered in the talk and in private channels and then always refused.

## Who decides?
- One function, `ws_voice_message_place($channel, $request)` (voice.php): '' for yes, else `voice_unavailable` (no speech service), `voice_closed`, or `voice_not_asked` (the talk alone). The list of tools (`ws_ai_tools()`), the tool's call and `ws_voice_message_check()` ask it, so they cannot differ.
- `ws_voice_message_offered()`: '' and `voice_not_asked` give the tool; the call then refuses with "In your own talk a voice message is made only when your message asks for one in so many words."
- `ws_voice_channel_allowed()` is unchanged: a recording of the person's in the talk is sent nowhere, and an answer to it is not spoken.

## How is "asked in so many words" judged?
- On the server, `ws_voice_asked_for()` in `includes/workspace/voice_talk.php`, loaded only for a talk: a sentence that names a voice message and asks for it, in Turkish, English, German, Spanish or French, whatever the site speaks.
- A refusal ("sesli mesaj gönderme"), a question about voice messages, one the person means to send, and "read it aloud" ask for none.
- Only the person's own message of that turn (`ws_voice_talk_message_asks()`): never its file, the screen or record it was asked on, quoted lines, code, words in quotation marks, an earlier line or a "yes" to the assistant's offer. When in doubt it is refused and the person writes it in so many words.
- A new language of the site is one row of `ws_voice_asked_words()` with its sentences in the test.

## What goes to the speech service?
- The text to be spoken, its language and the voice. Said under "Spoken answers" on the card "Voice message transcripts" and in its guide. The retention overview lists the transcripts alone, and the transfers list names a service's data as messages: neither changed.

## Where does it stand?
- `ws_voice_talk_send()`: a message with the sound under the person's line (not drawn, `ws_talk_design_line()`), named in the request's work file as `voices` (at most 4 an answer).
- `ws_talk_extras()` gives the answer `voices`; `pg_assistant_cards.js` draws the card under the answer: player, what it says (folded past 160 characters), "Download". The same in the column, the Workspace, the Artifact Canvas and the Studio's tab.
- The next turns are told what it said (`[voice message: …]`, `ws_talk_lines()`).

## And Claude?
- `POST /workspace/claude/requests/{id}/voice` (talk and Studio, `dry_run`, no MCP tool): the same rule and card. Its brief names the route when the request names a voice message.

## What is told where none is made?
- `ws_voice_message_told()`: beside a request that names a voice message, in a closed channel, on a task or in a note, one line tells the assistant or agent to say in one plain sentence that it cannot be sent here.

## What was tried?
- Sandbox with a stand-in speech service and with none: the talk, the Studio, a public and a private channel, Claude's route over HTTP; the sound opens for its person (200), not for another member (403) or a guest. Never a real service or a live model.

Tests: `tests/assistant_voice_own_talk_test.php`. Related: workspace-voice-message-route.md, assistant-windows-list.md, assistant-studio-made-cards.md, claude-talk-tools.md
