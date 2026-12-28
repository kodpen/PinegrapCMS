---
name: lang-keys-by-capitals
description: Two lang() keys that differ only in capitals ("Card Orders" / "Card orders", "Correct Existing Records" / "Correct existing records") are both kept while the code reads both
module: system_status, record_import_screen
---

## Are two keys that differ only in capitals a mistake?
- No: about 2,100 pairs stand in Turkish. A screen's title is in Title Case ("Correct Existing Records", "Card Orders"), a choice or a System Status tile in sentence case ("Correct existing records", "Card orders"). Both stay while the code reads both, although German, Spanish and French word them alike.
- "Card orders" is the tile's short name of the check "Card Orders" (`$short_labels` in `includes/fn/system_status.php`); "Correct existing records" is the choice beside "Add new records" on Import Submitted Forms, and a sentence there quotes it.
- Turkish words the two apart ("Kart Siparişleri" / "Kart siparişi"), so one key would change a screen in English and in Turkish.
- A key of a pair leaves every pack only when no code reads it.

Related: [[lang-pack-translating]]
