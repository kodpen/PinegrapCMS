---
name: workspace-voice-speech-keys
description: Which key the speech service of voice messages is called with, and when a Save removes the stored speech key; a key of one service never goes to another
---

## Which key does the speech service get?
- Its own key (`ws_voice_speech_key`) when one is stored.
- Else OpenAI's connection key when the speech has OpenAI's address beside another transcripts service (`pg_ai_connection_voice_speech_on_connection()`).
- Else the transcripts' key (`ws_voice_key()`, own or OpenAI's connection), but only while the speech is called on the transcripts' host and port: no address of its own, or the same host (`ws_voice_speech_key_shared()`, pure). Another host gets no key, and the card says "No key is entered for the speech service." (#17087).
- Why: before #17087 a speech address of another service with the key box left empty sent the transcripts' key, OpenAI's connection key included, to that service.

## When does a Save remove the stored speech key?
- When the address the speech is called at (its own, else the transcripts', else OpenAI's) moves to another host or port and no new key is typed (`ws_voice_speech_key_moves()`, pure, asked in `ws_voice_settings_write()`), as a provider change removes the transcripts' key (`ws_voice_settings_for_stored()`).

## What is not changed?
- The card's help still reads "Left empty, the transcripts' key is used." (no new text in #17087).
- Tests: tests/workspace_voice_hunt_two_test.php. The card: workspace-voice-speech.md.
