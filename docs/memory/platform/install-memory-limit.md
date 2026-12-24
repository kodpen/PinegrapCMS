---
name: install-memory-limit
description: The installer under the default memory_limit of 128 MB: the index of the templates the Design step reads (index.json), who builds it, the measured peaks, the test that warns early
---

## How does the Design step read the templates?
- From `pg_install_ui_design_templates()` (`includes/install/design.php`), which reads the index `includes/design_templates/index.json` (`includes/install/design_index.php`): one line a template with what its tile shows, its pages' keys, which of them a preview can open, and its starter kinds. The words are English; `lang()` translates them on reading.
- A line counts only while its `hash` is the hash of the template's file and the parts in its folder (CR not counted). A template changed or added since is read from its own files, so it is shown right without the index. After each one read so `gc_collect_cycles()` frees the circular references it leaves; `pg_design_templates_light()` (the editor home) reads every file still and does the same (#19607).
- How many stale ones 128 MB bears, the largest first, the page included (PHP 7.1, no OPcache): about 25 in Turkish; in English all 57, only just. The release packages carry the index (they are the whole tree).
- Its pages carry no titles: the step counts pages and opens them by key. A new thing on the tile needs its key in `pg_install_design_index_entry()`.

## Who builds the index?
- `php tools/build_design_index.php` (`--check` compares), run by every landing with the bundles (`tools/merge_train.php`, kind `template`). A PR that changes a template does not commit it.
- Only when `tests/install_memory_limit_test.php` asks for it is it committed: a PR that changes more than 20 templates, or a helper that changes what the tiles show. A conflict in it is settled by the train.
- The tool compares each line with the template in English and Turkish; a tile text that is not a plain `lang('…')` gives the template no line and exit 1.

## Why not read the template files?
- Without OPcache an included file leaves its strings, and on PHP 7.1 its closures, in memory until the request ends, however much of the array is dropped. The 57 templates cost 55 MB on 7.1 and 25 MB on 8.3 and grew with every landing: merge trains #19573 and #19579 stopped on it (2026-12-24, PR #19640).
- Symptom (issue #19290, PR #19310 before): `/pinegrap/install/` is a blank page with status 500, "Allowed memory size of 134217728 bytes exhausted" in a file of `includes/design_templates/`.

## What does each request need?
- Sandbox, no OPcache, peak MB: the installer's page, before and after PR #19640.

| | English | Turkish |
|---|---|---|
| PHP 7.1 | 134 → 84 | 154 → 101 |
| PHP 8.3 | 101 → 81 | 122 → 102 |

- `functions.php` alone is 73 MB on both. Until PR #20025 a translation added some 20 MB; its words are now read from an index (`core/lang-compiled-cache.md`), so the Turkish figures above are some 20 MB lower.
- A template's preview: up to 107. The request that installs the template: 94 (7.1, English), 120 (8.3, Turkish).

## What remains tight?
- The installation's POST, without OPcache: 124 of 128 on PHP 7.1 in English. The page raises the limit to 256M before `functions.php` (`request-memory-limit.md`), so only a host that refuses it is tight.
- On PHP 8.3 in Turkish it stopped over 128 in `includes/workspace/bootstrap.php`, which `upgrade_2026_11_0_ws_channel_owner_gone()` loads even with no channel member to look at (#19313, PR #19636). Without that step the POST took 112.

## Which test holds it?
- `tests/install_memory_limit_test.php` reads the step's list in Turkish in a process of its own with 128 MB, prints its peak (97 on 7.1) and fails when less than 10 MB is left. First see whether many templates are read from their files, then what `functions.php` loads.
