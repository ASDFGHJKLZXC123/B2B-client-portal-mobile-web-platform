# Third-Party Payment Provider Integration

## Overview

This document covers the integration between the B2B backend and the external payment provider.
The provider is the source of truth for account balances and transaction history.
We pull data from them (via a queued sync job and a scheduled poll); they push events to us via webhooks.

---

## Which service, which endpoints, which API version

| Item | Value |
|---|---|
| Service | External Payment Provider (sandbox: `https://api.payment-provider.test/v1`) |
| API version | v1 (pinned in `PAYMENT_PROVIDER_BASE_URL`) |
| Endpoints used | `GET /accounts/{id}`, `GET /accounts/{id}/transactions?cursor=&limit=100` |
| Webhook events received | `account.updated`, `transaction.created`, `transaction.updated` |

## Authentication

**Outbound calls (us → them):** Bearer token via `Authorization: Bearer <PAYMENT_PROVIDER_API_KEY>`.
Secret lives in `.env`; read via `config('services.payment_provider.api_key')`.
Never committed to the repo; see `.env.example` for the key names.

**Inbound webhooks (them → us):** HMAC-SHA256 over the raw request body using `PAYMENT_PROVIDER_WEBHOOK_SECRET`.
The provider places the lowercase hex digest in the `X-Webhook-Signature` header.
We verify with `hash_equals()` to prevent timing attacks.

## Push or pull?

Both:

- **Push:** Provider sends webhooks to `POST /api/v1/webhooks/payment-provider`.
  The endpoint logs the event and dispatches `SyncAccountTransactions` asynchronously.
- **Pull (scheduled):** `provider:sync --all` runs every 15 minutes via the Laravel scheduler.
  Each account with an `external_id` gets its own queued `SyncAccountTransactions` job.

## Data flow and source of truth

| Field | Source of truth | Direction |
|---|---|---|
| `accounts.balance` | Provider | Inbound (we overwrite on sync) |
| `accounts.currency` | Provider | Inbound |
| `accounts.status` | Provider | Inbound (mapped to our enum) |
| `transactions.*` | Provider | Inbound (upserted by `reference`) |
| `accounts.account_number` | Us | We generate; never sent to provider |
| `users.*` | Us | Not synced to provider |

## Rate limits

The provider imposes rate limits (consult their dashboard for exact numbers).
- Our HTTP client retries up to 3 times on 5xx / network errors with 500 ms initial backoff.
- On 429, `ProviderRateLimitException` is thrown; the sync job reads `Retry-After` and calls `$this->release()`.
- 4xx errors are **not** retried — they indicate a problem in our request.

## Provider contact and status page

| Item | Detail |
|---|---|
| Status page | https://status.payment-provider.test (check before raising a support ticket) |
| Support email | api-support@payment-provider.test |
| Dashboard | https://dashboard.payment-provider.test |

---

## Rotating the API key

1. Log in to the provider dashboard and generate a new API key.
2. Update `PAYMENT_PROVIDER_API_KEY` in the relevant `.env` file on each server.
3. Restart queue workers: `php artisan queue:restart` (workers pick up the new config on next boot).
4. Confirm: `php artisan provider:sync --all` should succeed without auth errors.
5. Revoke the old key in the provider dashboard.

There is **no code change** required — the key is read from config at runtime by `ProviderClient`.

## Rotating the webhook secret

1. In the provider dashboard, add a new webhook secret (they usually support two at once during rotation).
2. Update `PAYMENT_PROVIDER_WEBHOOK_SECRET` in `.env` and restart the web server.
3. Confirm: send a test webhook from the provider dashboard — it should be accepted.
4. Remove the old secret from the provider dashboard.

---

## Reconciliation

**Drift detection:** Compare `accounts.balance` and `accounts.last_synced_at` against the provider's
`GET /accounts/{id}` response. Run `provider:sync --all` as a nightly full reconciliation.

**Handling drift:**
- If our balance differs from the provider's, we trust the provider and overwrite.
- Transactions use `upsert` by `reference` (provider transaction ID), so re-syncing is always safe.
- Orphan transactions (in our DB but not in provider's history) should be investigated manually —
  they may indicate provider-side corrections or refunds we haven't received a webhook for.

---

## Debugging

```bash
# Tail logs for provider calls
tail -f storage/logs/laravel.log | grep provider

# Manually sync one user's account
php artisan provider:sync --user=42

# Check sync log
php artisan tinker --execute="App\Models\ThirdPartySyncLog::latest()->take(10)->get()->toArray()"

# Check failed jobs
php artisan queue:failed
php artisan queue:retry all
```

---

## Sandbox testing checklist (run manually before each release)

- [ ] `curl -H "Authorization: Bearer $SANDBOX_KEY" https://api.payment-provider.test/v1/accounts/{id}` returns 200
- [ ] `php artisan provider:sync --user=1` completes without error
- [ ] Data appears in the admin panel at `/admin/sync`
- [ ] Send a test webhook from provider dashboard → job dispatched, data updated
- [ ] Send webhook with wrong signature → 403, security event in logs
- [ ] Send same webhook twice → second is acknowledged as duplicate
- [ ] Set `PAYMENT_PROVIDER_BASE_URL=http://localhost:1` (dead host) → sync fails cleanly, lands in `failed_jobs`
