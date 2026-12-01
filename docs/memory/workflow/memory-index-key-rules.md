---
name: memory-index-key-rules
description: The hand-written key-rules block of each memory folder README, what tools/memory_index.php keeps and regenerates, when it stops with exit 1 and how a merge conflict in a README is settled
---

## What is the key-rules block and who writes it?
- The few rules every task in a memory area follows, written by hand between `<!-- key-rules:start -->` and `<!-- key-rules:end -->` in each `docs/memory/<folder>/README.md`, under `## Key rules`. 5-15 bullets, each naming the topic file that explains it.
- Added in PR #1052, when `.claude/skills` was folded into memory (`owner-rules.md`). A rule that changes is edited in the block and in its topic file together.

## What does tools/memory_index.php keep, and what does it regenerate?
- It keeps the block verbatim (blank lines at its edges trimmed). It regenerates everything else: the heading, the folder description (from `FOLDERS` in the tool), the README's `## Files` pointer, the folder's `INDEX.md` (one line per file from its frontmatter) and the whole top index `docs/memory/README.md`.

## Why are README and INDEX.md two files?
- 2026-11-09: the file lists made the ui and designer READMEs about 110 KB (some 30,000 tokens) and commerce and workspace about 70 KB, read whole by every session of that area for its few key rules. README.md now holds the rules (a few KB) and is read whole; `INDEX.md` holds the list and is searched: `grep -i 'word' docs/memory/<folder>/INDEX.md`, or `docs/memory/*/INDEX.md` across folders.
- A folder whose README does not exist yet gets an empty marker pair; the `## Key rules` heading appears only once the block has text.

## What does the optional `module:` field do?
- `module: comments, widgets_comments` in a memory file's frontmatter names the `includes/fn/` modules it describes; the tool writes `core/fn-modules.md` (module, then the files naming it) from those fields and lists it in the core README. The line does not count toward the 4 KB limit, so a full file can still carry it. It replaced two hand-written append-only lists (PR #2029).

## When does it stop with exit 1?
- "no single key rules block": a README without exactly one start line followed by one end line, usually an older copy taken during a merge. Take the file from `development` (`git checkout origin/development -- <file>`) and run again, or delete it if the folder has no key rules yet.
- "a merge conflict inside the key rules": conflict markers inside the block. Settle the block by hand (keep both sides' rules), then run again.
- "names no memory file": a `[[name]]` or `folder/file.md` (also `docs/memory/folder/file.md`) in a topic file or a decisions part pointing at a memory file that does not exist, often a finished, deleted plan. Correct the link or remove it. Plans are not checked: they name files to come; an embed `![[x]]`, a wildcard or a `<placeholder>` is not a link (`memory_index_broken_links()`, #8476).
- Also: a memory file over 4 KB, missing or invalid frontmatter, `name` not equal to the file name, a file outside a known folder; a `module:` field with a name that is not a file under `pinegrap/includes/fn/`. With `--check` (CI on a train and a push to development) a README or `INDEX.md` that differs from what the files produce fails too; `--files` (a pull request, which carries no generated list) skips that.

## How is a README conflict settled after a merge?
- Conflict in an `INDEX.md` or outside the block: run `php tools/memory_index.php`; it rewrites both files and the conflict is gone.
- Conflict inside the block: merge the rules by hand, then run the tool.
- Never resolve a folder README with `--theirs` from a branch whose README has no block, and never delete a README to regenerate it: the tool rebuilds it with an empty block and the folder's rules are lost. Restore the file from git instead, then check each folder README's block is intact. Taking one side's README whole drops the other side's key rule (#1382 lost one this way, restored before merging).

Related: docs/memory/workflow/git-branches-and-shared-files.md
