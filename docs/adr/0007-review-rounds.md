# ADR 0007: Each review is a round of its own

**Status:** Accepted, Phase 3 (decision D12)

## Context
A Helper who confirms a wrong due date needs a way to fix it: dismissing the deadline leaves the letter confirmed, and uploading the same file again is refused as a duplicate. Phase 2B stored the Helper's decision on each proposal row (`extracted_fields.status` and `encrypted_correction`), and `obligations.document_id` was unique, so a second review would have overwritten the first or failed.

## Decision
- `reviews`: one row per confirmation (round 1, 2…), with who confirmed it and, if it was reopened, who reopened it and when.
- `field_reviews`: what the Helper did with each field in that round, compared with the software's proposal. Corrections stay encrypted with the document's file key, with the same associated data as before (`correction:{field}`), so existing corrections moved into round 1 without being decrypted.
- `extracted_fields` keeps only the proposals. Each obligation points at the review that created it; `obligations.document_id` is no longer unique.
- Reopening (Helpers only) locks the document, dismisses the current deadline if it is still open (a done one stays done), and moves the letter back to "needs review". The review page then shows the last confirmed values, with the proposal as a hint (D14).

## Consequences
- The full history of a letter's reviews is kept, and each deadline can be traced to the round that created it.
- "At most one open deadline per letter" is enforced by the code under the document's row lock, not by an index.
- Corrections are bound to their document and field, not to their round, so someone who can write to the database could swap a correction between rounds of the same letter. Reading a database copy (threat 3) is unaffected.
- The migration can be undone only while no letter has been reopened.
