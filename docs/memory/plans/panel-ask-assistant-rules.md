---
name: panel-ask-assistant-rules
description: Plan panel-ask-assistant, the rules every step keeps: what leaves a screen (a tag or a few words, never its HTML), whose rights read, one talk for the card and the drawer, the cost on a screen load
priority: 6
---

## What leaves the screen?
- What the person typed, the assistant's tag, and at most one of: the tag of the screen's record (PA3), or the screen's name with its named filters in words (PA4).
- Never the screen's HTML, a field's value, a value typed and not saved, the address bar's query, a text typed into a list's search field, a file's content.
- The person sees what goes before it goes: the chip above the field shows it, and its close button takes it off.

## Whose rights read?
- The line is an ordinary channel message sent by the person through `ws_send`; the assistant reads a record or a report with the asker as the caller (`workspace/workspace-ai-reading-tools.md`). Nothing in this plan reads a record for the assistant or adds a way around those rights.
- A chip is drawn only for a record `ws_refs_resolve()` resolves for this person: a record they may not open gets no chip and no tag.
- The assistant's limits (a person's waiting requests, the channel's switches, the daily token counter) are those `ws_send` and the kicks check today. No step adds a limit or lifts one.

## Where is the talk kept?
- In the channel, as its messages: everybody who reads the channel sees it. The drawer says so and names the channel.
- The browser keeps the talk's ids only, under the card's key (`pg_dashboard_v2_ai_chat_store()`): the card and the drawer show one talk. A line asked in the drawer is on the dashboard's card and the other way round.
- No table, no `config` row, no file. "New chat" empties the kept ids; the messages stay in the channel.

## What may a screen load cost?
- A screen that draws the button runs no query for it beyond what the top bar runs today; PA2's PR body gives the query count of one list screen before and after.
- Who can be asked and in which channel is read when the drawer opens, by one `api.php` action; a closed drawer sends nothing and polls nothing.
- One copy of the chat module on a page: the dashboard and the top bar ask for the same bundle key (`pg_js_bundle_urls()`).

## How are the names written?
- English through `lang()`, Turkish with `php tools/tr_add.php`: "Ask the assistant" is "Asistana sor", "New chat" is "Yeni sohbet", "About: {var:1}" is "Hakkında: {var:1}", "About: this list" is "Hakkında: bu liste", "About: this report" is "Hakkında: bu rapor".
- The card's own sentences are used again where they fit (`pg_dashboard_v2_ai_chat()`); a sentence is not written twice with two wordings.
- No inner word reaches the screen: not "subject", "view", "tag", "chain" or "root".

## What does every PR body carry?
- An answer to each line of its step's "What must not be skipped?", the tests it ran, what it could not verify.
- For a screen step, "Screen check" with the states its file names, each named under its picture.
