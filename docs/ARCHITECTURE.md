# Architecture

Letterbridge is one Laravel application: server-rendered Blade pages with htmx, a MySQL database, the database queue and the scheduler. The business rules live in a plain-PHP core, `src/Domain`. The decisions behind each part are in the [ADRs](adr/).

## From upload to reminder

```mermaid
sequenceDiagram
    autonumber
    actor U as Helper or Member
    participant W as Web app
    participant V as Vault (disk)
    participant DB as MySQL
    participant Q as Queue worker
    participant T as pdftotext and Tesseract
    actor H as Helper
    participant S as Scheduler
    participant M as Mail

    U->>W: Upload a PDF, JPEG or PNG
    W->>W: Check the type by content, clean and scale photos, refuse duplicates
    W->>V: Encrypt with a new file key, wrapped by the master key
    W->>DB: Document "uploaded" and its activity entry, in one transaction
    W-->>Q: Queue ReadDocument
    U->>W: The status page asks every 2 seconds (htmx)
    Q->>DB: Document "reading"
    Q->>V: Decrypt into a private temporary folder
    Q->>T: Read each page (PDF text, or OCR when a page has too little text)
    Note over Q,T: The folder is deleted in finally, whatever happens
    Q->>DB: Page text encrypted with the file key, document "extracting"
    Q-->>Q: Queue ExtractFields
    Q->>DB: Proposed fields with where they were found (encrypted), document "needs_review"
    H->>W: Open the review page
    W->>DB: Decrypt proposals and page text, highlight each source
    H->>W: Correct and confirm
    W->>DB: Review round, field decisions, sender, deadline "open", document "confirmed", activity entry, in one transaction
    loop Every 15 minutes
        S->>DB: reminders:send claims each due reminder with a unique row, then queues SendReminder
    end
    Q->>DB: Check again: not sent, deadline still open, reminders on, less than 24 hours late
    Q->>M: Email 7 days and 1 day before the deadline, at 08:00 in the member's time zone
```

A letter that cannot be read ends as "failed" with a reason: `unreadable` (too little text, so a new photo is needed), `too_many_pages`, or `processing_error` (our side, so a Helper can try again).

## Data model

This diagram matches the migrations in [`database/migrations`](../database/migrations). Laravel's own tables (`sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `password_reset_tokens` and `migrations`) are left out. Dotted lines are references without a foreign key, and `created_at` and `updated_at` are left out.

```mermaid
erDiagram
    users ||--o| household_members : "user_id (unique: one household each)"
    households ||--o{ household_members : "has"
    households ||--o{ household_invitations : "has"
    users ||--o{ household_invitations : "invited_by"
    households ||--o{ documents : "has"
    users |o--o{ documents : "uploaded_by"
    documents ||--o{ document_texts : "one per page"
    documents ||--o| extractions : "document_id (unique)"
    extractions ||--o{ extracted_fields : "proposes"
    documents ||--o{ reviews : "one per round"
    users |o--o{ reviews : "confirmed_by, reopened_by"
    reviews ||--o{ field_reviews : "one per field"
    households ||--o{ counterparties : "has"
    households ||--o{ obligations : "has"
    documents ||--o{ obligations : "one per round"
    reviews ||--o{ obligations : "created"
    counterparties |o--o{ obligations : "sender"
    users |o--o{ obligations : "confirmed_by, status_changed_by"
    obligations ||--o{ reminder_deliveries : "has"
    household_members ||--o{ reminder_deliveries : "receives"
    users ||..o{ personal_access_tokens : "tokenable (polymorphic)"
    households ||..o{ activity_log : "household_id"
    users |o..o{ activity_log : "actor_id"

    users {
        bigint id PK
        string name
        string email UK
        timestamp email_verified_at
        string locale
        string password "hashed"
        string remember_token
    }
    households {
        uuid id PK
        string name
        string timezone
    }
    household_members {
        bigint id PK
        uuid household_id FK
        bigint user_id FK, UK
        string role "helper or member"
        string language
        string timezone
        bool reminders_enabled
    }
    household_invitations {
        uuid id PK
        uuid household_id FK
        string email
        string role
        string language
        string timezone
        bigint invited_by FK
        timestamp expires_at
        timestamp accepted_at
        timestamp email_failed_at
    }
    documents {
        uuid id PK
        uuid household_id FK
        bigint uploaded_by FK
        text original_name "encrypted with APP_KEY"
        string mime
        int size_bytes
        string sha256 "unique per household"
        string vault_path
        string wrapped_key "file key, wrapped"
        string status
        string failure_reason
        smallint page_count
    }
    document_texts {
        bigint id PK
        uuid document_id FK
        smallint page
        string method "pdf text or ocr"
        text encrypted_text "file key"
        int word_count
    }
    extractions {
        bigint id PK
        uuid document_id FK, UK
        string extractor
    }
    extracted_fields {
        bigint id PK
        bigint extraction_id FK
        string field
        text encrypted_value "file key"
        string confidence
        smallint source_page
        int source_start
        int source_end
    }
    reviews {
        bigint id PK
        uuid document_id FK
        smallint round "unique per document"
        bigint confirmed_by FK
        timestamp confirmed_at
        bigint reopened_by FK
        timestamp reopened_at
    }
    field_reviews {
        bigint id PK
        bigint review_id FK
        string field
        string status "accepted or corrected"
        text encrypted_correction "file key"
    }
    counterparties {
        bigint id PK
        uuid household_id FK
        string name "unique per household"
    }
    obligations {
        uuid id PK
        uuid household_id FK
        uuid document_id FK
        bigint review_id FK
        bigint counterparty_id FK
        string document_type
        timestamp due_at
        bigint amount_cents
        string account_last4
        string status "open, done or dismissed"
        bigint confirmed_by FK
        bigint status_changed_by FK
        timestamp status_changed_at
    }
    reminder_deliveries {
        bigint id PK
        uuid obligation_id FK
        bigint household_member_id FK
        string kind "unique with obligation and member"
        timestamp scheduled_for
        timestamp sent_at
    }
    personal_access_tokens {
        bigint id PK
        string tokenable_type
        bigint tokenable_id
        text name
        string token UK "SHA-256 of the token"
        text abilities
        timestamp last_used_at
        timestamp expires_at
    }
    activity_log {
        bigint id PK
        uuid household_id
        bigint actor_id
        string action
        string subject_type
        string subject_id
        json metadata "counts and IDs, no letter content"
        string ip
        timestamp created_at
    }
```

Which values are stored unencrypted, and why: [SECURITY.md, decision D8](SECURITY.md#what-is-stored-unencrypted-decision-d8).

## Components

| Path | What lives there |
| --- | --- |
| `src/Domain` | Plain-PHP rules (`Letterbridge\Domain`): statuses, roles, money, due dates, extraction, reminder times |
| `app/Http` | Thin controllers, Form Requests for validation, API resources |
| `app/Policies` | Who may see and change what |
| `app/Uploads`, `app/Vault` | The upload pipeline and envelope encryption |
| `app/Reading`, `app/Jobs` | Reading letters in the background, then extracting fields, then sending reminders |
| `app/Review`, `app/Obligations` | Reviewing, confirming and reopening letters; marking deadlines done or dismissed |
| `app/Activity` | The append-only activity log and the activity page |
| `app/Translation`, `lang/` | Labels, letter summaries and translations ([lang/README.md](../lang/README.md)) |

### Domain core

`src/Domain` has no Laravel imports, so its rules can be read and tested without the framework; an architecture test enforces this. The app layer calls it for every decision: whether a status may change (`DocumentStatus::canTransitionTo()`), who may review (`HouseholdRole`), that a household keeps a Helper (`MembershipRules`), and when a reminder is due (`ReminderSchedule`). [ADR 0001](adr/0001-plain-php-domain-core.md)

### Accounts and households

Fortify handles registration, email verification, login and password reset, with our own Blade views. Each person belongs to at most one household, as a Helper or a Member. Policies scope every household route, and an outsider gets the same 404 as for a household that does not exist. [ADR 0003](adr/0003-fortify-for-authentication.md)

### Uploads and the vault

`StoreDocument` checks the file type by content, re-encodes photos to remove metadata and scales them down, refuses duplicates by SHA-256, and encrypts the file. Each file gets its own key, which is wrapped by the master key and bound to the document's ID. Downloads stream through an authorized route. [ADR 0002](adr/0002-vault-file-format-and-key-wrapping.md), [ADR 0004](adr/0004-scale-down-stored-images.md)

### Reading

`ReadDocument` decrypts the file into a private temporary folder and reads it with `pdftotext`, or with Tesseract for photos and pages with too little text. The tools run through `ToolRunner` (Laravel's Process, built on Symfony Process), with argument arrays and time limits. The page text is stored encrypted with the document's own file key, and the folder is deleted in `finally`. [ADR 0005](adr/0005-encrypt-extracted-text-with-the-file-key.md)

### Extraction and review

`RuleBasedExtractor` (in the domain core) proposes the letter type, sender, amount, due date, account reference and action, each with a confidence and the place in the text where it was found. A Helper checks each proposal on the review page, with the source highlighted, then confirms. Confirming records every field as accepted or corrected and creates the deadline. A confirmed letter can be reopened, which starts a new review round and keeps the old one. [ADR 0006](adr/0006-rule-based-extraction-with-source-spans.md), [ADR 0007](adr/0007-review-rounds.md)

### Deadlines, summaries and reminders

A deadline (`obligations`) is open, done or dismissed. Every member sees a short summary of each confirmed letter in their own language, built from the deadline and fixed sentences only. `reminders:send` claims each reminder once and queues it, and `SendReminder` checks everything again before it emails. [ADR 0008](adr/0008-reminder-delivery.md)

### Activity log

Every change is recorded in the same transaction as the change itself. The log is append-only, in the application and in MySQL, whose triggers refuse updates and deletes ([ADR 0010](adr/0010-append-only-log-enforced-in-mysql.md)). It has no foreign keys, so the history outlives what it describes, and its details are IDs, counts and labels such as a role, never letter content, file names or email addresses. Helpers see it as plain sentences on the activity page.

### API

Sanctum personal access tokens with two abilities (`obligations:read`, `obligations:write`), which expire after 90 days. `/api/v1` uses the same policies as the web pages, and actions taken through it are marked in the activity log. [ADR 0009](adr/0009-api-tokens.md), [API.md](API.md)
