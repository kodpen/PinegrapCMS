---
name: workspace-voice-answer-sound-wait
description: An answer to a recording drawn before its sound waits for it (#17089): channel.voice_speaks, speakAnswer()'s 12 s wait, heardAnswer() on the redraw, words read once
---

## What went wrong? (#17089)
- The answer message is written first and its sound made afterwards (`ws_voice_answer_spoken()` after the write on Claude's answer route, `ws_ai_finish_answer()` and `ws_mcp_agent_post()`). A screen that looked at the channel during the speech call drew the answer without a file, `speakAnswer()` read it with the browser's `speechSynthesis`, and the redraw with the sound (after `ws_message_touch()`) played nothing.

## What does the screen do now?
- The channel payload carries `voice_speaks` (`ws_channel_detail()`, channels.php): `ws_voice_channel_allowed()` and `ws_voice_speech_ready()`, the two conditions on the channel and the site under which `ws_voice_answer_spoken()` makes a sound.
- `speakAnswer()` (workspace.js): an answer to the viewer's own recording drawn without a sound, in a channel with `voice_speaks`, is not read at once; `awaitAnswerSound()` keeps a timer per message for `answerSoundWait` (12,000 ms: the speech call and the next look at the channel).
- `heardAnswer()` runs after `replaceMessage()` for each message in `ws_sync`'s changed list: an answer that waits and now carries an audio file ends the wait and plays its player (`playAnswer()`).
- No sound within the wait: the words are read once (`readAnswer()`), only where the message is still on the screen and the tab in sight. A sound arriving after that is not played as well. Without `voice_speaks` the words are read at once, as before.

## Why not make the sound before the answer is written?
- The speech call can take up to `WS_VOICE_CALL_TIMEOUT` (120 s) or fail; holding the answer for it would delay every answer to a recording while the service is slow or down. The text is posted at once and only the browser's reading waits, at most 12 s.

## What was checked?
- tests/workspace_voice_answers_test.php runs `speakAnswer()` and `heardAnswer()` under Node with stubbed timers: the wait, the sound played on the redraw, the words read once after the wait, nothing waiting without `voice_speaks`. Not heard in a browser nor run against a speech service.
