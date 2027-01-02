---
name: decisions-made-product-502
description: Decisions made, product part 502 (2027-01-01 and 02): what 2026.11.0 waits for; its update package stays full; the update's own languages come after it; no interim release for two faults
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-501.md`.

## Which of the five works set apart on 2026-12-26 hold 2026.11.0? (owner, 2027-01-01 and 02, agent channel polls 713 and 714, messages 14727, 14736 and 14841)
- Asked (14727): none of the five had a plan; after the release, the two on the move first, or all five first? Owner, in his own words: "5ini hemen başlatalım neden bekliyor anlamadim".
- Asked (14736), once the five were read from their source: does the release wait for the classic page types and for the update that carries a site's own languages? Owner: "İkisini de beklesin".
- Asked (14841), as the language steps change `includes/fn/update.php`, which is not touched before a release: does the language work wait, or the rule? Owner: "Dil işi sonraki sürüme kalsın".
- So: the classic page types alone hold 2026.11.0 (`plans/legacy-types-unchanged.md`). The language work starts once it is out (`plans/update-own-languages.md`). The other three landed: the forms' page cache, the shipping promise's markup, typed ERP documents' named taxes.

## Is the update package of 2026.11.0 built without the new languages? (owner, 2027-01-01, agent channel poll, message 14744)
- Asked: German, Spanish and French are new in 2026.11.0, so a released site could update with a package that leaves them out (68 to about 59 MB). Owner: "Bu sürümde değişmesin", as he said on 2026-12-25.
- Binds: the package is built full; the tool that builds it is not changed for this release.

## Do two faults of the released version get an interim release? (owner, 2027-01-02, agent channel poll, message 14807)
- Asked: two faults found on 2026.4.10 on 2027-01-01 are fixed on `development`; an interim release for them, or with 2026.11.0? Owner: "Yeni sürüm yetsin".
- Binds: nobody changes the released branch for them; the fixes carry a `[SECURITY]` changelog line in 2026.11.0.

Related: docs/memory/plans/legacy-types-unchanged.md, docs/memory/plans/update-own-languages.md, docs/memory/release/update-package-size.md
