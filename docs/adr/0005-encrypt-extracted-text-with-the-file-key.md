# ADR 0005: Encrypt extracted text with each document's file key

**Status:** Accepted, Phase 2

## Context
Phase 2 stores the text read from each page, and later the values extracted from it (amounts, dates, account numbers). That text *is* the letter, so it needs the same protection as the file. Laravel's `encrypted` cast would use `APP_KEY`, which every request uses and which also signs sessions and links. Encrypting directly with the vault master key would make a future master-key rotation re-encrypt every page.

## Decision
- `DocumentVault::encryptText()` and `decryptText()` encrypt text with the document's own random file key (ADR 0002), unwrapped only for the call and wiped afterwards.
- The cipher is `crypto_aead_xchacha20poly1305_ietf` with a fresh random 24-byte nonce. It is stored as `t1:` + base64(nonce + ciphertext).
- The associated data is `letterbridge-text:{document id}:{purpose}`, for example `page:1`. Text copied to another page, purpose or document fails to decrypt.
- Models never decrypt automatically. Only the code that needs plaintext calls `decryptText()`, after authorization.

## Consequences
- A leaked `APP_KEY` or database copy reveals no letter content.
- A master-key rotation only re-wraps file keys. Destroying a document's wrapped key makes its text unreadable too.
- Each call unwraps the file key once. That costs microseconds, which is fine at a few pages per document.
- Text cannot be searched or sorted in SQL. Fields that need sorting are stored separately and listed in SECURITY.md.
