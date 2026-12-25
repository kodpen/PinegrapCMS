---
name: application-access-connect-step
description: Step 3, Connect, of New application and of a new secret: the one token first, the pair folded, what each starting point shows, the tick that frees Close, Escape without the tick
---

## What does Connect show once an application is made?
- The box "One token" first: the name `PINEGRAP_TOKEN`, the value masked, an eye, and Copy as the filled button; under it a quiet chip that copies `PINEGRAP_TOKEN=…` as one line.
- Then a closed fold, "If you need the key and the secret apart", and the chosen starting point's guide as numbered steps.
- The automation platform asks for the pair alone: its fold is open and starts with the site address. Every other start with a secret keeps the fold closed.
- "I copied the token" frees Close; the foot says that the token is not shown again once the window is closed.
- A new secret for an application that exists opens this step alone, without the Step line.

## What does a start without a token show?
- The sign-in application and team devices have no secret: no box, no tick and no sentence about a token. The step says what connects instead: the MCP address and the sign-in, or the client key and the sign-in address.

## Where may the token be, and where not?
- In the text of that one page, never in an attribute, an address, the browser's storage or history, a log line or an error. The session hands it over once; closing or leaving takes it out, so a reload or Back does not show it (tests/api_app_new_window_test.php).

## What when the browser refuses to copy?
- The value is shown and selected and a sentence says so (`api_settings_copy_button()`), for the environment line too.

## What happens to a refused Create?
- The window opens again on the refused step with everything typed, the field marked and in focus (`api_app_new_refused()`, `$_SESSION['software']['api_new_typed']`, read once). A reload starts empty.

## Does the tick lock the page?
- No, it is a help. Leaving the page by the browser asks nothing. Escape or the backdrop without the tick keeps the window and says why; the token is never dropped without a word. A browser closes a dialog at a second Escape without asking: the script opens it again.

Related: docs/memory/api/application-access-new-sheet.md, docs/memory/api/application-access-drawer-guides.md, docs/memory/api/application-access-keys.md
