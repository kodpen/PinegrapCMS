---
name: decisions-made-product-220
description: Decisions made, product part 220 (2026-12-12): nothing of the Kodpen API's own side is written into this repository; the problem report's intake goes to a coordinator the owner assigns
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-219.md`.

## Is the Kodpen API's side of a feature written into this repository? (owner, 2026-12-12, agent channel poll 117, message 1934)
- How it came up: the problem report's steps SR3 and SR5 wait for SR2, the intake on the Kodpen API, which lives in Kodpen's private repository. No coordinator worked there. The architect proposed to write the intake's contract and a brief for that repository here, so a worker could build SR3 against it.
- Owner (2026-12-12): "api kısmının bilgilerini bu depoya sızdırmıyoruz, hosting platform kararları riski, uygun bir koordinatörü yakın zamanda bu iş için depoya erişir ekilde atıyacağım"
- So: no contract, brief, schema, limit, retention rule or screen of the vendor's side is written in this repository, in memory, a plan, an issue or a PR. This repository is public, and such text would show how the hosting platform is run.
- What stays here: what the site itself does and sends (`platform/vendor-api-client.md`, the client's own test vectors), and the fact that a step waits for the vendor's side.
- SR2 is given out by a coordinator the owner assigns, with access to that repository. When the steps that wait for it go out here: `decisions-made-product-221.md` (`plans/site-problem-report-steps.md`).
- The same holds for any later plan with a part on the Kodpen API: this repository names the step and that it is the vendor's, nothing more.
