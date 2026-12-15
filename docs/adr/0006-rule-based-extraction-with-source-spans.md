# ADR 0006: Rule-based extraction that points at its source

**Status:** Accepted, Phase 2B

## Context
Phase 2 must find the kind of letter, the sender, the amount, the due date, the account reference and the action required, with no AI (AI stays off until Phase 4). A Helper has to confirm every value, so they need to see quickly why the software proposed it and how sure it is. Letters come in English, Spanish and Vietnamese.

## Decision
- `RuleBasedExtractor` in `src/Domain/Extraction` is plain PHP: labelled patterns per language ("Amount due", "Total a pagar", "Số tiền"), date formats including day-first Vietnamese dates, and keyword lists for the letter type.
- Each proposal carries a `SourceSpan` (page and byte offsets) and a `Confidence`: high for a labelled value with a full date, medium for weaker evidence, low for a guess (no year, an unlabelled amount, "other" type). The review page highlights the span and flags anything below high.
- Values are normalised in the domain (`Money` in cents, `DueDate` as a calendar day in the household's time zone), and proposals are stored encrypted (ADR 0005) with extractor name `rules-v1`.

## Consequences
- Fully testable and explainable: ten synthetic sample letters with correct answers run in the unit tests and through the real tools.
- Accuracy on real mail is unknown. The rules were written alongside the sample letters, so their scores do not measure real-world performance.
- Unusual layouts give missing or low-confidence fields, which the Helper fills in. Phase 4 can add an AI extractor behind the same `ExtractionResult`, compared against these samples.
