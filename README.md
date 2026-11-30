# PromptForge

Image generation on top of the Pixelforge API. Laravel 13, Vue 3, Inertia 3, Tailwind 4, Postgres.

You write a prompt, see a price range, and pay Pixelforge's cost plus 25% when the image is done. Failed generations are free. Operators get a profit report.

Buying credits is simulated: no payment is taken.

## Live demo

https://pixelforge.narcisonunez.com

Register, add credits on **Credits**, then generate. The accounts listed under Setup are for local use only.

## Setup

You only need Docker.

```bash
cp .env.example .env
docker compose build
docker compose run --rm app composer install
docker compose run --rm app php artisan key:generate
docker compose run --rm app php artisan migrate --seed
docker compose up -d
```

Open http://localhost:8088. The first start takes a bit longer while `vite` installs packages.

| User                | Password   | Role     |
| ------------------- | ---------- | -------- |
| `test@example.com`  | `password` | User     |
| `admin@example.com` | `password` | Operator |

Both start with $10. Postgres is on `127.0.0.1:54320`.

## Trying it

To generate images, set `PIXELFORGE_API_KEY` in `.env`. Without it you can still sign in, buy credits and see price estimates.

1. Sign in as the test user.
2. Write a prompt and pick low quality (the cheapest). The price range updates as you type.
3. Click Generate and watch the status change.
4. Check **Credits**: a hold, its release and the final charge.
5. Sign in as the operator and open `/admin/report`.

### Webhooks

Optional. Without them, status updates arrive by polling, a few minutes late.

```bash
docker compose --profile tunnel up tunnel
```

Set `<tunnel URL>/webhooks/pixelforge` as the webhook URL in the Pixelforge dashboard, and copy the signing secret to `PIXELFORGE_WEBHOOK_SECRET`.

## Tests

With the containers running. No API key needed.

```bash
docker compose exec app php artisan test
docker compose exec app vendor/bin/phpstan analyse
docker compose exec app vendor/bin/pint --test
docker compose exec vite npx vp check
docker compose exec vite npx vue-tsc --noEmit
```

## Design notes

**Money**

- Amounts are integer nanodollars, in PHP and in the browser. No floats.
- Cost is calculated with the rates Pixelforge fixed on that generation. The price adds the markup, rounded up.
- Submitting holds the maximum estimate. When it finishes, the hold is released and the exact price charged.
- Balances come from a ledger. A unique index on `(generation_id, type)` prevents double charges.

**Pixelforge**

- Each generation is saved before calling the API. Its UUID is the idempotency key.
- Rate and concurrency limits re-queue the job. `overloaded` backs off and gives up after 5 tries.
- A timeout may or may not have created the generation, so it is retried with the same key.
- Webhooks are signature-checked and deduplicated, and status only moves forward.
- `pixelforge:reconcile` runs every minute to catch missed webhooks.

**Report**

`/admin/report` groups by the UTC day a generation completed and compares each day with `GET /v1/usage`.

## Deploying

A DigitalOcean droplet running `compose.production.yaml`. Secrets live in `/opt/pixelforge/.env` on the server.

```bash
git push
./bin/deploy            # HEAD, or ./bin/deploy <sha|tag>
```

To make someone an operator, run this on the server in `/opt/pixelforge`:

```bash
docker compose -f compose.production.yaml exec web php artisan tinker \
    --execute 'App\Models\User::where("email", "you@example.com")->update(["is_admin" => true]);'
```

Use a different Pixelforge API key per environment, so webhooks and usage don't mix.
