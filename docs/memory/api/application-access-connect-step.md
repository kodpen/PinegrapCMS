---
name: application-access-connect-step
description: Step 3, Connect, of New application and of a new secret: the one token first, what each starting point shows, an agent's set-up with its sketch and start text, the tick that frees Close
---

## What does Connect show once an application is made?
- The box "One token" first: the name `PINEGRAP_TOKEN`, the value masked, an eye, and Copy as the filled button; a line says it is for a program that asks for a single token (#23700: one was pasted where the pair was asked). Under it a quiet chip that copies `PINEGRAP_TOKEN=…` as one line.
- Then a closed fold, "If you need the key and the secret apart" (for a program that asks for two values), and the chosen starting point's guide as numbered steps.
- The automation platform asks for the pair alone: its fold is open and starts with the site address. Every other start with a secret keeps the fold closed.
- "I copied the token" frees Close; the foot says that the token is not shown again once the window is closed.
- A new secret for an application that exists opens this step alone, without the Step line.

## What when a part was refused after Create?
- An alert above the token: agent, channel, return addresses (`problems` of `api_new_credentials`, #22493).

## What does a start without a token show?
- The sign-in application and team devices have no secret: no box, no tick and no sentence about a token. The step says what connects instead: the MCP address and the sign-in, or the client key and the sign-in address.

## What does Connect show for an agent in a channel?
- "Where will the agent run?": "On my computer · knock" (chosen first) and "In the cloud · polling", each with one sentence, its numbered steps and, beside them, a sketch of a "New environment" dialog whose rows carry the steps' numbers (`includes/api/app_agent_setup.php`; the rows are data, no product name). No script is printed.
- The choice changes what is shown and copied, nothing that is stored: the agent's Door stays as it is on its AI agent tab, Poll for a new one. So the start text says that the instructions win where they describe the other way, and that the agent then tells the person (`workspace/agent-start-text.md`).
- One button, "Copy the start text"; its small line names the chosen way. The text stands hidden, one a way, and is shown only when the browser refuses the copy. With the Workspace off there is no start text and the step says so.
- The switch is a listener on the page in `assets/js/api_app_new.js`, so it also serves the guide on an application's Connect tab; nothing is posted and no unsaved mark appears.
- The allowed domain is the host alone of the Site API's address. On a site without https, on localhost or on a private address the cloud way says that it cannot be reached instead of promising that it works.
- A new secret for an application that has an agent opens the same set-up (`start` = `agent` in the rotate branch; only for an administrator, as the AI agent tab).

## Where may the token be, and where not?
- In the text of that one page, never in an attribute, an address, the browser's storage or history, a log line or an error. The session hands it over once; closing or leaving takes it out, so a reload or Back does not show it (tests/api_app_new_window_test.php).

## What when the browser refuses to copy?
- The value is shown and selected and a sentence says so (`api_settings_copy_button()`), for the environment line too.

## What happens to a refused Create?
- The window opens again on the refused step with everything typed, the field marked and in focus (`api_app_new_refused()`, `$_SESSION['software']['api_new_typed']`, read once). A reload starts empty.

## Does the tick lock the page?
- No, it is a help. Leaving the page by the browser asks nothing. Escape or the backdrop without the tick keeps the window and says why; the token is never dropped without a word.

Related: docs/memory/api/application-access-new-sheet.md, docs/memory/api/application-access-drawer-guides.md, docs/memory/api/application-access-keys.md, docs/memory/workspace/agent-start-text.md
