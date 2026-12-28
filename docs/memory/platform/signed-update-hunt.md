---
name: signed-update-hunt
description: Bug hunt of an honest site taking a release with two signatures (#22707), panel and Download Assistant: what was run on a made-up release, the faults fixed, what is left
module: update, update_download, slh_dsa
---

## What was checked?
- A made-up release 2026.12.0 with test keys (P-384 and SLH-DSA-SHA2-192s), Turkish letters in the manifest and a local https server: the panel from check to the upgraded database, and the Download Assistant over a site and on an empty server.
- Two people at once: the second is told that another update replaces the files, nothing breaks; a window closed in the replace step starts again and finishes.
- Rolling back from the installer after an update over a beta build stopped before its steps.
- Read clean: the 32 KB cap and line ends in both twins, `slh_dsa.php` on 32-bit PHP (byte strings for the tree index), backup and rollback, the System Status lines on updates and OpenSSL.

## What was fixed? (#22707)
- The assistant never cleared the opcode cache: the site stayed on the old code after "updated" (`download-assistant-download-and-unpack.md`).
- A site on a beta build that moved to a later version never ran the steps its version got after that build; panel, assistant and the installer's rollback (`update-beta-builds.md`, `update-rollback-installer.md`).
- Without ZipArchive the panel downloaded the whole package, then said it "holds another version" and logged a security event; both now ask first (`pg_vendor_update_server_error()`).
- Without cURL the assistant read a cut answer as whole: "signature does not verify" instead of "did not answer".
- The panel's text for an OpenSSL without P-384 named no way out.
- Tests: `update_build_test.php`, `update_backup_test.php`, `vendor_update_steps_test.php`, `download_assistant_signature_test.php`.

## What is left?
- A byte order mark before the signature's first line refuses the release in both twins alike; an honest server sends none.
- The Site Log line of a refusal in the download step (`update_download.php`) is English, the replace step's goes through `lang()`.
- A site that left a beta build before this fix lacks the skipped steps still: "Run the database upgrade steps again" on Repair Software runs them (`release/rerun-upgrade-steps.md`).
- Not tried: PHP 7.1, 32-bit PHP and a full disk with a real run; they were read only.
