# Load testing the sending pipeline (dry run)

The real pipeline is tested end to end: Laravel campaign runner → queue → engine HTTP API →
(simulated) WhatsApp socket → signed callbacks → Laravel. Only the WhatsApp socket is fake:
Baileys is never loaded, so nothing can reach WhatsApp.

## Safety

> **Permanent rule (docs/PLAN.md §10):** load tests run only in dry-run mode and **never on the
> shared production server** (it hosts SMMstarz and msg.msgcrm.in, has no swap, and MariaDB was
> OOM-killed once during a load test there). Use a separate disposable machine with its own
> database. No real WhatsApp test sends without the owner's explicit approval.

- **Engine.** Dry run needs `ENGINE_DRY_RUN=1`. The engine refuses to start in that mode unless the
  database name contains `dev`, `test` or `load`.
- **Load-test command.** `msgsaas:load-test` refuses to run in production, and refuses unless the
  engine's `/health` reports `dry_run: true`.
- **Fake numbers and contacts.** Simulated numbers get phones `919990000xxxxx`, and the test
  contacts are in `9199800xxxxx`. Neither range is ever sent to.

## Running it (on a separate machine, never the shared server)

Run these as the app user in a dev checkout. Give each process a high OOM score (`echo 900 > /proc/self/oom_score_adj`):
this server has no swap and MariaDB must never be the process the kernel kills.

```bash
# 1. engine in dry-run on :8091 (own env file: dev DB, Redis DB 7, prefix msgsaas-dev:engine:,
#    callback URL http://127.0.0.1:8097/internal/engine/events, ENGINE_DRY_RUN=1)
ENGINE_ENV_FILE=~/launch-tmp/engine-dev.env node engine/dist/index.js &
# 2. callback receiver with 4 workers (closer to PHP-FPM than the single-process dev server)
(cd public && PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8097 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php) &
# 3. a Redis queue worker
QUEUE_CONNECTION=redis php artisan queue:work redis --queue=default --sleep=1 --tries=1 &
# 4. test
QUEUE_CONNECTION=redis php artisan msgsaas:load-test setup --numbers=3
QUEUE_CONNECTION=redis php artisan msgsaas:load-test run --messages=10000 --min=0 --max=0 --scenario --hourly-cap=600 --report=report.json
QUEUE_CONNECTION=redis php artisan msgsaas:load-test run --messages=300 --min=3 --max=8   # realistic gaps
php artisan msgsaas:load-test gaps <campaign-id>     # inter-send gap distribution per number
php artisan msgsaas:load-test cleanup
```

The `--scenario` run does the following:

| Time | Action |
|---|---|
| 30 s | caps the last number at `--hourly-cap` per hour |
| 2 min | drops number 2 (engine force-disconnect) |
| 4 min | reconnects number 2 |
| 6 min | pauses the campaign |
| 7 min | resumes the campaign |

Dry-run behaviour can be tuned with these env variables:

| Variable | Default |
|---|---|
| `ENGINE_DRY_RUN_LATENCY_MS` | 40-250 |
| `ENGINE_DRY_RUN_FAIL_RATE` | 0.01 |
| `ENGINE_DRY_RUN_DELIVER_MS` | 500-3000 |
| `ENGINE_DRY_RUN_READ_RATE` | 0.6 |
| `ENGINE_DRY_RUN_READ_MS` | 3000-15000 |

## Results (2026-12-02, the only run; stopped early by the owner)

This run was on the shared server, before the rule above existed. It was stopped at the owner's
request after **2,843 of 10,000** sends, because MariaDB had been OOM-killed during it. The 300-message
realistic-gap run and the 20-message live test were cancelled.

| Measure | Result |
|---|---|
| Throughput, 3 numbers, gap 0 s | 1.9–2.0 msg/s (≈ 115/min); 0.65 msg/s per number |
| Throughput, 2 numbers (one at its cap) | 1.47 msg/s |
| Ceiling | The runner sends at most one message per number per tick, and ticks are ≥ 1 s apart. Real campaigns enforce a gap of ≥ 3 s, so ≤ 0.33 msg/s per number by design. The pipeline is not the limit. |
| Failover | Number 2 force-disconnected at 2 min: it stopped (75 sends) while numbers 1 and 3 carried on. Reconnected at 4 min: it resumed. |
| Pause / resume | 0 sends during the 60 s pause; full speed again within 10 s of resume |
| Hourly cap (600) on number 3 | Stopped at exactly 600 sends in the hour (580 campaign + 20 from the trial run) |
| Duplicates | 0 of 2,843 (no phone messaged twice) |
| Receipts | 2,842 delivered and 1,726 read (60% read was simulated): callbacks kept up |
| Engine | ≈ 110 MB, 1.4% CPU avg |
| Queue worker | ≈ 68 MB, 2.7% CPU |
| Callback PHP workers | ≈ 40 MB each, 7% CPU avg |
| MariaDB | +≈ 10% CPU, 800–900 MB |
| Bottleneck found | **Server memory**: 6 GB, no swap, about 2 GB used by other tools. A type check on top of the test pushed it to 6.0 GB and the kernel killed MariaDB. Fixes: cgroup caps on MsgCRM, fewer FPM/Horizon workers, `oom_score_adj` on builds, and no load tests on this server. |
| Resilience seen | The dev queue worker exited when the DB went away, and the campaign's tick chain was lost. `campaigns:watchdog` re-armed it (on live it runs every minute, so this heals by itself). Live Horizon and the engine were restarted by PM2, and the test number reconnected 10 s after the DB came back. |
