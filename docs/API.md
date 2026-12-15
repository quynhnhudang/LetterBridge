# Letterbridge API (v1)

A small JSON API for a household's deadlines and the status of its letters (decision D23). It never returns letter text, extracted field values, file names or uploads.

## Tokens

Create a token on the **API tokens** page (link in the page header, `/settings/api-tokens`). Any household member may create tokens for themselves (D24). Each token:

- has one or both abilities: `obligations:read` (see deadlines and letter statuses) and `obligations:write` (mark deadlines done; Helpers can also dismiss them);
- is shown once, when it is created;
- stops working after 90 days, and can be revoked at any time on the same page;
- shows when it was last used.

Creating and revoking a token appear in the household's activity, without the token's name or secret. Expired tokens are deleted a day after they expire (`sanctum:prune-expired`, daily).

The API accepts tokens only, never the browser's login session. Send the token as a Bearer token, and ask for JSON:

```sh
TOKEN='1|…'                      # from the API tokens page
B=http://localhost/api/v1        # your APP_URL plus /api/v1
H=<household-id>
```

## Endpoints

| Method and path | Ability | Who |
| --- | --- | --- |
| `GET /households` | `obligations:read` | The households you belong to, with your role |
| `GET /households/{household}/obligations?status=open` | `obligations:read` | Members. `status` is `open` (default), `done` or `dismissed` |
| `GET /households/{household}/obligations/{obligation}` | `obligations:read` | Members |
| `POST /households/{household}/obligations/{obligation}/done` | `obligations:write` | Members |
| `POST /households/{household}/obligations/{obligation}/dismiss` | `obligations:write` | Helpers |
| `GET /households/{household}/documents/{document}` | `obligations:read` | Members: the letter's status only |

```sh
curl -s -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" $B/households
curl -s -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" "$B/households/$H/obligations?status=open"
curl -s -X POST -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" "$B/households/$H/obligations/<obligation-id>/done"
```

A deadline looks like this (synthetic data):

```json
{
  "data": {
    "id": "01a277e5-0b10-773f-a861-3a3d9a4c1f6e",
    "document_id": "01a277cc-b63e-7dca-b857-b697950401bc",
    "type": "bill",
    "status": "open",
    "counterparty": "Sample Power Co.",
    "due_date": "2027-01-15",
    "due_at": "2027-01-16T04:59:59Z",
    "amount_cents": 8712,
    "amount": "$87.12",
    "account_last4": "0093",
    "status_changed_at": null
  }
}
```

`due_date` is the due day in the household's time zone; `due_at` is the end of that day in UTC. A letter's status has `id`, `status`, `failure_reason`, `page_count`, `uploaded_at` and `obligation_id`.

## Errors

Errors are JSON with a `message`:

| Status | When |
| --- | --- |
| 401 | No token, an unknown, expired or revoked token, or only a browser session |
| 403 | The token lacks the ability, or a Member tries to dismiss |
| 404 | The household, deadline or letter does not exist **or is not yours**: both get exactly `{"message": "Not found."}` |
| 409 | The deadline was already marked done or dismissed |
| 422 | An unknown `status` filter |
| 429 | More than 60 requests a minute with one token |
