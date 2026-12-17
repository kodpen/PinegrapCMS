---
name: pr-text-at-words
description: An @ word in a PR text, comment, issue or commit message mentions a GitHub account: write it as a code span; which tool refuses it; #8454, #15618
---

## Why does an @ word need a code span?
- The repository is public. GitHub reads every word that starts with `@` in a PR text, a PR comment, an issue or a commit message as a mention of the account with that name, notifies it and subscribes it to the thread.
- Written inside backticks it is plain text. This holds inside a quoted sentence and a table cell too. A fenced block is plain text as well.

## What happened?
- #8454 (2026-11-10): the PR text quoted the Workspace's own sentences with an agent handle and a mention example in them. GitHub mentioned three unrelated accounts and subscribed them to the PR. A notification that went out cannot be recalled.
- #15618: a quoted Workspace sentence with a sample agent handle mentioned an unrelated account, which then commented on the PR. The rule was kept by hand only until then; #16044 made the tools refuse it.

## Which tool refuses what?
- `check_pr_at_words()` in `tools/check_pr.php` finds every `@` followed by a letter outside a code span, a fenced block and an HTML comment. An e-mail address (a letter, digit or underscore before the `@`) and "@ picker" (a space after the sign) are no mention.
- Commit messages: `tools/check_pr.php`, run by `git push` (`tools/pre_push.sh`) and by CI's branch guards, refuses a commit of the branch whose message holds one, naming the word. Only the branch's own commits are read; a merge train, development, main and Dependabot skip it.
- PR body: the Screen check run (`--screen-only`, CI gives the body in `PG_PR_BODY`, `.github/workflows/screen-check.yml`) refuses a body that holds one, naming each word; it runs again on every edit of the body.
- Any text before it is sent (a PR body, an issue, a comment): `php tools/check_pr.php --text=<file>` (`-` reads standard input). `claim-work.md` lists it among the steps before a PR is opened.

## How is it undone?
- Correct the text at once, the words inside code spans: GitHub unsubscribed the three accounts by itself within a minute (timeline events `unsubscribed`).
- A commit message keeps its @ word unless the commit is rewritten, and it mentions again each time a rewritten commit is pushed: reword it before the push (`git commit --amend`), which the push guard asks for.

## Where does it come up?
- Workspace work above all: agent handles, mention examples, the text of the @ picker, and strings that look like an e-mail address.
