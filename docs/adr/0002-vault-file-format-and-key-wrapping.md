# ADR 0002: Vault file format and key wrapping

**Status:** Accepted, Phase 1

## Context
Uploaded letters are highly sensitive. A copy of the disk or database must not reveal them, files may be several megabytes, and a damaged or swapped file must never be shown as genuine.

## Decision
Envelope encryption with PHP's sodium extension (`App\Vault\SodiumDocumentVault`):
- Each file gets a random 32-byte key and is encrypted with `crypto_secretstream_xchacha20poly1305` in 64 KB chunks. The chunk that reaches the end of the file is tagged FINAL.
- File layout: 1 version byte (`0x01`), the 24-byte stream header, then the encrypted chunks.
- The file key is wrapped with `crypto_aead_xchacha20poly1305_ietf` using the master key `LETTERBRIDGE_VAULT_KEY` and a random 24-byte nonce. The associated data is `letterbridge-document:{document id}`. It is stored as `v1:` + base64(nonce + ciphertext) in `documents.wrapped_key`.
- `decrypt()` unwraps the key and checks the header before returning a chunk generator, so most failures happen before a download starts.

## Consequences
- Every chunk is authenticated. Changes, missing final chunks and appended data are detected.
- Memory use stays flat for large files.
- Binding the key to the document ID stops swapped keys or files from decrypting.
- Version markers allow a future format or master-key rotation. Rotation is not implemented yet (see SECURITY.md).
- Losing the master key makes every file unreadable. It must be backed up separately from the data.
