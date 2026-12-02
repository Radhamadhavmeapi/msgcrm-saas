# Monitoring and alerts

Two layers:

1. **Watchdog on this server** (`php artisan platform:watchdog`, every minute from the scheduler).
   It covers everything it can see from inside the server and alerts the platform admin by email,
   WhatsApp and browser push.
2. **A free external monitor** (UptimeRobot or Better Stack). It covers the one case the watchdog
   can't report: the whole server being down. When that happens there is no cron, no PHP and no mail
   on this server.

## 1. Watchdog

Settings are in **Admin → Settings → Alerts**.

| Check | Fires when | Default |
|---|---|---|
| Site / API down | `https://login.msgcrm.in/up` or `https://loginapi.msgcrm.in/up` fails, tested through nginx on this server, twice in a row | — |
| WhatsApp engine down | `127.0.0.1:8090/health` fails twice in a row | — |
| Queue stuck | more than N jobs have waited over 5 minutes, including delayed jobs that are overdue (twice in a row) | 20 |
| Failed jobs spike | N or more jobs failed in the last 15 minutes | 5 |
| Disk | disk use is above N% | 85% |
| Number disconnected | any customer number lost its connection more than N minutes ago and is still down; deliberate logouts and QR timeouts don't count | 10 min |
| Backup failed | the last off-server backup failed, there has been no success in 26 h, or there has been no local nightly backup in 26 h | — |
| SSL | a certificate for the app, API or an extra domain (default `msgcrm.in`) expires within N days or is invalid; checked hourly | 14 days |

How alerts are sent:

- **De-duplicated.** Each problem has a key and is sent once when it starts.
- **Reminders.** While a problem lasts, it is sent again every N hours (default 6; 0 turns reminders off).
- **Resolved message.** A "✅ Resolved" message goes out when the problem clears, with how long it lasted.
- **Blips stay quiet.** A problem that clears before anyone was told is dropped silently.

Channels:

- **Email:** to the addresses in the Alerts tab, or to every super admin if that field is empty.
- **WhatsApp:** sent from the *platform alerts number* (one of your own connected numbers) to the
  phones you list. If the engine itself is down, this channel is down too, so email and push still go.
- **Push:** goes to super admins who allowed browser notifications. It uses the Web Push keys.

**Send test alert** in the Alerts tab sends one test message through every configured channel.

Run the checks without sending anything:

```bash
cd ~/app && php artisan platform:watchdog --dry
```

Active alerts also appear at the top of **Admin → Command centre**.

## 2. External monitor (free)

### Endpoints to watch

| URL | Expect | Means |
|---|---|---|
| `https://login.msgcrm.in/health` | HTTP 200, body contains `"status":"ok"` | app, database, Redis and the WhatsApp engine all answer (503 otherwise) |
| `https://msgcrm.in` | HTTP 200 | marketing site |

`/health` returns no versions or internals. Its result is cached for 15 s and requests are limited
to 120 per minute.

### UptimeRobot (free plan: 50 monitors, 5-minute interval)

1. Sign up at uptimerobot.com, then go to **+ New monitor**.
2. Monitor type **HTTP(s) - Keyword**:
   - URL: `https://login.msgcrm.in/health`
   - Keyword: `"status":"ok"`, set to alert when the keyword is **not** found
   - Interval: 5 minutes
3. Add a second monitor of type **HTTP(s)**: `https://msgcrm.in`, interval 5 minutes.
4. Under **Alert contacts**, add your email. The mobile app gives push alerts, and Telegram also works.
5. Optional: under **SSL & domain expiry**, turn on SSL expiry reminders for both monitors.

### Better Stack (free plan: 10 monitors, 3-minute interval, status page)

1. Sign up at betterstack.com → **Uptime** → **Create monitor**.
2. Settings:
   - Alert us when: **URL becomes unavailable**
   - URL: `https://login.msgcrm.in/health`
   - Under *Advanced*: Expected status code 200, and "Request body should contain" `"status":"ok"`
   - Check frequency: 3 minutes
3. Repeat for `https://msgcrm.in`.
4. Under **On-call**, add your email and the mobile app. Phone/SMS needs a paid plan.
5. Optional: create a public status page from the two monitors.

### When the external monitor fires but the watchdog says nothing

That usually means the server or its network is down. In order:

1. Check the hosting panel or VPS console.
2. `ssh` in and run `systemctl status nginx msgsaas-php-fpm` and `pm2 ls`. Then check `df -h` and `free -m`.
3. Run `curl -s https://login.msgcrm.in/health` to see which check fails.
4. If the server is gone for good, restore it with docs/RESTORE.md.
