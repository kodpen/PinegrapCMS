---
name: workspace-voice-hunt
description: Bug hunts of Workspace voice messages: what was fixed (#11809, #17087), what read clean, what was left, so the next hunt skips it
---

## What did the hunts fix?
- #11809: a transcript for a recording deleted during the call, an OAuth recording asking, bytes that are no sound sent, an empty text kept as done, an error page kept as a sound (tests/workspace_voice_hunt_test.php).
- 2026-12-17: a spoken answer kept on an answer deleted meanwhile (`ws_voice_speak_keep_refusal()`).
- #17087 (tests/workspace_voice_hunt_two_test.php):
- A recording asking for a voice message got two: the assistant's voice message, then its answer spoken too. Now `ws_voice_answer_spoken_already()` (workspace-voice-spoken-answers.md).
- A speech address of its own with no key of its own was sent the transcripts' key, OpenAI's connection key included. Now `ws_voice_speech_key_shared()` (workspace-voice-speech-keys.md).
- A speech address moved to another host kept the stored speech key. Now `ws_voice_speech_key_moves()`.
- The sender's browser's text was kept for a file that is no sound or over 6 MB. Now `ws_voice_browser_file_rule()` (workspace-voice-browser-route.md).

- #17090: the 5-minute cap was held by bytes only; now the container header's length too (workspace-voice-length-cap.md).
- #17091: an expired discussion's purge left its `ws_voice` rows; now `ws_voice_channel_purge()` (workspace-voice-discussion-purge.md).

## What read clean (#17087)?
- `ws_voice_channel_allowed()` and its callers: queue, run (re-checked at the call), announce (public only), spoken answers, the voice route and Pinegrap AI's tool.
- The job: claim, retry/hold/fail, watchdog asks once, done only from `running`, delete for everyone moving or dropping the row.
- Readers: `ws_voice_transcripts()` skips deleted messages; search, palette, bells and recaps keep their reach rules; `file.voice` only on audio files with a row.
- `ws_voice_js_strings()` holds every `voice_*` text the screen uses.

## What was left?
- `speakAnswer()` may read an answer to a recording with the browser's voice when the screen gets the answer before its sound: the sound is made after the answer is written (Claude's, Pinegrap AI's and the agent's routes): #17089.
- The card's help "Left empty, the transcripts' key is used." does not say "for the same service".
