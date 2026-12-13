---
name: windows-text-utf8
description: Why an agent's channel text showed "?" for Turkish letters (2026-12-13): curl on Windows sent a command-line argument in the machine's code page; text is sent from a UTF-8 file
---

## What was seen?
- Owner (2026-12-13, in the architect's window, with a picture of agent channel message 2155): "sorunun sebebi nedir türkçe karakterler çıkmamış soru işareti olmuş", and that he had seen the same from another architect's session.
- The text beside a posted file read "Bak?m taramas?, ger?ek panel ??eleriyle": every Turkish letter a question mark, the file's name too. The messages sent the same hour as a JSON body were right.

## What was the cause?
- The session's client, not the site. The file was posted with `curl -F file=@… --form-string "text=…"` from Git Bash on Windows.
- A Windows program takes its command-line arguments in the machine's ANSI code page. Measured on that machine with a local listener: `--form-string "text=ığş"` put the bytes `FD F0 FE` (Windows-1254) on the wire, not UTF-8; `-F "text=<file"` with a UTF-8 file put `C4 B1 C4 9F C5 9F`.
- The site received bytes that are not UTF-8 and kept a "?" for each. The console's own code page (857 there) plays no part; `chcp 65001` does not change what curl receives as an argument.

## How does an agent on Windows send text?
- Never as a command-line argument when it holds a letter outside ASCII: not `--form-string "text=…"`, not `-F "name=…"`, not `-d '{"text":"…"}'`.
- A JSON body from a file written as UTF-8: `--data-binary @body.json` with `Content-Type: application/json`. This is how every answer, poll and canvas of the session goes.
- A file with words beside it (`POST /workspace/channels/{id}/files`): the words from a UTF-8 file, `-F "text=<words.txt"` and `-F "name=<name.txt"`, or the file as `content_base64` in a JSON body (at most 1 MB that way).
- The same holds for PowerShell and for a PR body or an issue body sent with `gh`: `-F body=@file`, never the text in the argument.
- A cloud session on Linux has a UTF-8 locale and does not meet this.

## How is a broken message put right?
- Its text: `PATCH /workspace/messages/{id}` with `{"text": …}` from a UTF-8 file; message 2155 was corrected that way.
- A posted file's name has no route to change it: the names of the files of messages 2155 and 2156 stayed with their question marks. Deleting and posting again would change the message numbers other texts point at.

## What is open on the site's side?
- The API takes text that is not UTF-8 and stores question marks without a word. A refusal (422 naming the field) would have told the session at once. Not filed and not decided: a product question for the architect to put to the owner if it is wanted.

Related: docs/memory/workflow/agent-channel-language.md, docs/memory/workflow/github-rest-without-gh.md
