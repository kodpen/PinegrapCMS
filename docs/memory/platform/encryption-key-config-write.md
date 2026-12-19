---
name: encryption-key-config-write
description: How Reset Encryption Key writes the new key into data/config.php: only the ENCRYPTION_KEY define changes, and a file where it is not found for sure is not written
module: encryption_key
---

## How does a key reset write config.php?
- `pg_encryption_key_config_content($content, $old, $new, $defined)` (`includes/fn/encryption_key.php`) builds the text; `security.save.php` writes it with `pg_write_config_file()` before `pg_reseal_run()`.
- Not defined: a define line is added (`pg_config_insert_line()`). Defined: the one single-quoted `define('ENCRYPTION_KEY', '…');` is replaced, matched with `pg_config_define_value_pattern()`.
- Another shape (double quotes): the old key's text is replaced only where it occurs once in the file.
- Otherwise it answers `''` and the save stops with "its line in the config.php file could not be found", before anything is written or sealed.
- It also answers `''` when the single-quoted define holds another key than the request runs with (`pg_encryption_key_config_key()` reads it).

## How are two resets at once kept apart?
- A save sent twice: the second request started with the old key while the first wrote its new key and sealed values with it; a third key written over it left those values under a key that existed nowhere.
- `security.save.php` takes `GET_LOCK(pg_encryption_key_reset_lock(DB_DATABASE), 0)` first ("another reset is running"), then refuses a file whose key is not the request's own ("it was reset again since this page was opened"). Added in #16946.

## Why not a replace over the file?
- Until #13322 the save did `str_replace($old, $new, $content)`. A define holding the same text (a database name equal to the key) changed with it, and an escaped key (a quote in it) or an empty one was not found: the file kept the old key while every value was sealed with the new one, which then existed nowhere.
