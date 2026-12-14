---
name: decisions-made-product-232
description: Decisions made, product part 232 (2026-12-14): after the security review: legacy file screens removed, no backups for a Manager, guest orders join verified accounts only, the API sign-in's second step
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-231.md`.

## What did the owner decide after the 2026-12-14 security review? (owner, 2026-12-14, agent channel message 2242)
- The review's report is a note of the agent channel ("Güvenlik taraması raporu — 14 Aralık 2026"); what a finding is and how it is used is never written in the repository (`SECURITY.md`). This file holds only the behaviour decided.
- His words: "edit_file.php add_file.php ve view_files.php edit_design_file.php bu sayfalar legacy kaldırabiliriz. g2 uygulansın. gerisi önerdiğin yolla."
- Legacy file screens: `edit_file.php`, `add_file.php`, `view_files.php` and `edit_design_file.php` are removed, not repaired. The step that removes them first names what reaches each screen and the screen that does its work today; work with no other screen is asked of the owner.
- A record screen checks the record it then writes: the remaining screens are brought to `core/record-gate-request-id.md` in one sweep.

## Who may see and download a backup?
- Owner: "yönetici fazladan yetkiye sahip olabilir o yüzden yedekleri indiremesin veya göremesin". A Manager (role 2) neither sees the Backups screen nor makes or downloads a backup; Designer (1) and Administrator (0) do. Restore stays with the Administrator.
- This replaces the "manager and above" rule of #62 item 3 for backups (`decisions-made-access.md`).

## Which account does a guest order join?
- Owner: "eposta doğrulanmış hesaba bağla yerinde". With auto-registration on, a guest order joins an existing account only when that account's e-mail address is verified; otherwise the order stays a guest order. Order history for verified accounts is kept (#67 item 8's feature).

## What does the site chat tell a member about staff?
- Owner: "g4 normal, son görülme alamasın yeterli". A member talking to staff is by design; a signed-in member is not given a staff member's last seen time.

## What else did he settle?
- Feedback (`platform/send-feedback.md`) stays open to every role that reaches the panel.
- `changelog.txt` may stop being served by a site; the change log can move to pinegrap.com. A step of its own, not started.
- The API's username and password call is what the automated upgrade uses: a change to how such a call is treated changes the upgrade's side in the same step.

## What happens to the API sign-in's second step? (architect, 2026-12-14; the owner left it: "4. soru için karar sende")
- `POST /auth/login` never gives a token after one step to an account that has any second step set up, a passkey included. Where the API cannot offer that account's second step, the sign-in is refused and the answer says which step is needed. This corrects the passkey work's note on the API (`core/passkey-decisions.md`, `core/passkey-second-factor.md`) when the step is built.

## How is the install screen's lock opened? (owner, 2026-12-14, agent channel poll, request 1491: "İki adım da sorulsun")
- An administrator with a second step set up passes it to open the lock too, and a disabled account cannot open it: the install screen keeps the panel's sign-in rules. This replaces "the install screen lock stays password only" of `core/two-step-sign-in.md`, corrected when the step is built.
