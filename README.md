# PromptForge

Image generation on top of the Pixelforge API: Laravel 13, Vue 3, Inertia 3, Tailwind 4, Postgres.

Users write a prompt, see a price range before submitting, watch the generation move through its states, and are charged exactly Pixelforge's cost plus 25% once it finishes. Failed generations are free. Operators get a daily/per-user profit report reconciled against `GET /v1/usage`.

## Running it

Everything runs in Docker (PHP 8.5, Node 24, Postgres 18):

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
```

- App: http://localhost:8088 (`admin@example.com` / `password` is an operator, `test@example.com` / `password` a regular user; both start with $10)
- Vite dev server: port 5179
- Postgres: `127.0.0.1:54320`
- `queue` and `scheduler` containers run the queue worker and `pixelforge:reconcile` every minute

Set `PIXELFORGE_API_KEY` and `PIXELFORGE_WEBHOOK_SECRET` in `.env`. To receive webhooks locally:

```bash
docker compose --profile tunnel up tunnel   # prints a https://….trycloudflare.com URL
```

Use `<that URL>/webhooks/pixelforge` as the key's webhook URL in the Pixelforge dashboard.

Tests run against a separate Postgres database:

```bash
docker compose exec app php artisan test
docker compose exec app vendor/bin/phpstan analyse
docker compose exec vite npx vp check && docker compose exec vite npx vue-tsc --noEmit
```

## How money works

- **Integer nanodollars everywhere** (`App\Billing\Nanodollars`). Pixelforge reports costs with 9 decimals, so every amount is a whole number of nanodollars and no floats are involved, in PHP or in the browser (`resources/js/lib/money.ts` uses `BigInt`).
- **Provider cost** = Σ tokens × rate per 1M tokens (`App\Billing\Pricing`). It uses the `rates` returned on the generation, which Pixelforge fixes at creation, not the current price list.
- **User price** = provider cost × 1.25, rounded up to the nanodollar. With today's rates every cost is a multiple of 2,500 nanodollars, so the markup is exact and the rounding never actually triggers. The markup is stored on each generation, so changing it later doesn't affect generations already running.
- **Estimate**: output and reference-image tokens are exact. Text tokens are within ±15% of `ceil(chars / 4)`, counting Unicode characters, not bytes. Reasoning tokens fall in a range set by the quality. The UI shows the min–max range.
- **Balances use a ledger** (`credit_transactions`). On submit, the maximum possible price is held. When the generation finishes, the hold is released and the exact price is charged. If it fails, the hold is released. A unique index on `(generation_id, type)` makes a double charge impossible even if the application logic were wrong. `users.balance_nanos` is a cached sum, updated under a row lock in the same transaction.

## How it copes with Pixelforge

**Submitting** (`App\Jobs\SubmitGeneration`)

- The generation row is created _before_ calling Pixelforge, and its UUID is sent both as the `Idempotency-Key` and in `metadata`. A webhook that arrives before the create request returns can still be matched to it.
- `rate_limit_exceeded` and `concurrency_limit_exceeded` re-queue the job after `Retry-After`. The job also checks our own queued/processing count first, so it doesn't spend requests from the 60/min budget when all 3 slots are busy.
- `overloaded` backs off exponentially and gives up after 5 attempts. Nothing was created and the user isn't charged.
- Timeouts and connection errors are ambiguous: Pixelforge may or may not have created the generation. The generation is flagged `submission_uncertain` and retried with the same idempotency key, and it is never failed locally because it may be running and billable.
- Content-policy rejections and the daily quota fail immediately with a clear message.

**Webhooks** (`App\Generations\WebhookProcessor`, `App\Generations\GenerationSync`)

- The HMAC signature is checked over the raw body with a constant-time comparison, and timestamps older than 5 minutes are rejected.
- Events are deduplicated by event id (unique index, `insert … on conflict do nothing`). The insert and the state change happen in the same transaction: if processing fails, the event isn't recorded, we return 500, and Pixelforge retries.
- States only move forward: pending → queued → processing → succeeded/failed. A late `processing` after `succeeded` is ignored, and final states never change. The generation row is locked while an event is applied.
- **Reconciliation** (`pixelforge:reconcile`, every minute): delivery isn't guaranteed, so generations whose last update is more than 2 minutes old are polled with `GET /v1/generations/{id}`. Generations that were never accepted are resubmitted. It is the same idempotent `GenerationSync::apply` the webhooks use.

## Admin report

`/admin/report` (operators only) shows credit spend, provider cost and profit per day, per user, and per day × user. Days are bucketed by the **UTC day the generation completed**, which is how Pixelforge bills. Each day is compared with what `GET /v1/usage` reports for this API key, and mismatches are flagged.

## Deploying

Production is a DigitalOcean droplet running `compose.production.yaml` (FrankenPHP with automatic HTTPS, a queue worker, the scheduler and Postgres). It deploys a pushed commit, never the local working tree:

```bash
git push
./bin/deploy            # deploys HEAD; or ./bin/deploy <sha|tag>
```

The script checks out that commit on the server, builds the image, runs migrations and restarts the containers. Secrets live only in `/opt/pixelforge/.env` on the server.

Use a separate Pixelforge API key per environment, so each environment gets its own webhooks and `/v1/usage` matches its own records.
