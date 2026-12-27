---
name: assistant-public-channel-told
description: What a request tells an assistant "public" means (open to the team's members, and whether a guest reads it), where it is said, and when the sentence about the own talk is asked for (#22359)
---

## What does "public" mean to an assistant?
- `ws_ai_public_told()` (`answer_readers.php`) says it where a request calls its channel public: open to the team's members, and whether a guest reads it (`ws_change_channel_outsider()`, the check the tools ask; an unanswered question counts as a guest).
- Without it a model took "public" for the whole world and refused a contact's telephone and address without looking them up, six times of seven (#22359).
- It gives no leave: what is handed over the tools decide (`assistant-contact-values.md`).

## Where is it said?
- In the channel's line, "Channel: #… (public: …", `ws_ai_channel_context()`: Pinegrap AI, a model assistant and Claude, in the first message and in `read_channel`.
- In the rule about readers (`ws_ai_answer_readers_rule()`) where no guest reads: a discussion of a public channel, a task in one and the short answer to an added line hear it there.
- `GET /workspace/channels/{id}/context` gives the kind as a word; its description says what `public` is.
- Not said: a private channel, a guest's room and a direct message go by their kind alone; an outside agent's brief and a flow's job name no kind.

## When does the answer end with "I can tell you more in our own talk."?
- Only when something asked for was not found, and put into the language of the request: `lang()` gives it in the panel's language, and a model copied it in Turkish under an English answer that had found everything (#22359).

Related: assistant-answer-readers.md, assistant-contact-values.md, assistant-past-address-mask.md
