---
name: assistant-public-channel-told
description: What a request tells an assistant "public" means (the team, and whether a guest reads it), and what to do there when asked for a contact's telephone or address (#22359, #22427)
---

## What does "public" mean to an assistant?
- `ws_ai_public_told()` (`answer_readers.php`) says it where a request calls its channel public: open to the team's members, and whether a guest reads it (`ws_change_channel_outsider()`, the check the tools ask; an unanswered question counts as a guest).
- Without it a model took "public" for the whole world and refused a contact's telephone and address without looking them up, six times of seven (#22359).
- Those words change nothing of what is handed over: the tools decide that (`assistant-contact-values.md`).

## Why does the request also say what to do with a contact's values?
- Who reads alone was not enough: with it a model refused 10 times of 13, without reading the contact, and gave "the whole team reads it" as the reason (#22427). The general rule on personal data (`core/ai-prompt-rules.md`) was the only line that named telephones and addresses.
- `ws_ai_answer_readers_rule()` adds a line of its own in a public channel no guest reads, a discussion of it and a task in it: asked for a contact's telephone, e-mail or address, the task needs it, so read the record and give what the reading returns, or say that no such record was found.
- "The task needs it" are the general rule's own words, so the two agree; that rule stays as it is, as every prompt of the site ends with it, the ones that only write a text too.
- The line also takes away the reasons seen: the channel is public, the team reads it, it was refused there before. And it says not to advise deleting such an answer.
- The short answer to an added line has no tools: it hears that the work reads the record, and gives no value itself.
- Not said: with a guest among the readers, in a private channel, in the own talk, in a flow's job.

## Where is it said?
- In the channel's line, "Channel: #… (public: …", `ws_ai_channel_context()`: Pinegrap AI, a model assistant and Claude, in the first message and in `read_channel`.
- In the rule about readers (`ws_ai_answer_readers_rule()`) where no guest reads: a discussion of a public channel, a task in one and the short answer to an added line hear it there.
- Claude's brief carries no rule about readers: it has the channel's line alone, inside a data block, where an instruction would not count.
- `GET /workspace/channels/{id}/context` gives the kind as a word; its description says what `public` is.
- Not said: a private channel, a guest's room and a direct message go by their kind alone; an outside agent's brief and a flow's job name no kind.

## When does the answer end with "I can tell you more in our own talk."?
- Only when something asked for was not found, and put into the language of the request: `lang()` gives it in the panel's language, and a model copied it in Turkish under an English answer that had found everything (#22359).

Related: assistant-answer-readers.md, assistant-contact-values.md, assistant-past-address-mask.md
