## Putting it online

The app runs on any PHP 8.4+ host with PostgreSQL: a small VPS with nginx and PHP-FPM, a
platform like Render, Railway or Fly, or anything that runs the `Dockerfile` in this repository
(Node builds the assets, Composer installs PHP, FrankenPHP serves it).

### The quick way: Render's free plan

1. Push this repository to GitHub and sign up at [render.com](https://render.com) (no card for
   the free plan).
2. **New → Blueprint**, pick the repository. Render reads `render.yaml`: one web service and one
   PostgreSQL database, both free.
3. It asks for `APP_KEY`. Generate one locally with `php artisan key:generate --show` and paste
   it (`base64:...`). Keep it: NIKs, NPWPs and bank accounts are encrypted with it.
4. First deploy takes about five minutes. The container migrates, seeds the demo data
   (`HRIS_DEMO=true` in the blueprint) and serves the site; log in with the demo accounts shown
   on the login page.

What "free" costs you: the service sleeps after 15 minutes without traffic, so the first visit
after a quiet spell takes about a minute, and a free database expires 30 days after it is
created. For a demo link on a CV that is usually fine; moving to a paid plan, Railway or Fly is
a change of environment values, not of code.

### A Hugging Face Space and a Neon database (Docker Spaces now need a paid PRO account)

Render asks some new accounts for a card to verify them, even for free services. This route
used to need no card, but since late 2026 Hugging Face only hosts Docker Spaces for PRO
accounts. The steps still work on a PRO account:

1. **Database:** sign up at [neon.com](https://neon.com), create a project in Singapore and copy
   the connection string (`postgresql://user:password@host/dbname?sslmode=require`).
2. **Space:** sign up at [huggingface.co](https://huggingface.co), then **New Space** → name it
   `mini-hris`, SDK **Docker**, visibility **Public**, hardware **CPU basic (free)**.
3. In the Space's **Settings → Variables and secrets**, add the values from the checklist below:
   `APP_KEY`, `APP_URL` (`https://<user>-mini-hris.hf.space`), `DB_CONNECTION=pgsql`, `DB_URL`
   (the Neon string), `HRIS_DEMO=true`, `HRIS_TRUSTED_PROXIES=*`, `SESSION_SECURE_COOKIE=true`,
   `HRIS_BLIND_INDEX_KEY`, `PASSKEYS_USER_HANDLE_SECRET`.
4. Create a write token at [huggingface.co/settings/tokens](https://huggingface.co/settings/tokens),
   save it as `deploy/huggingface/token.txt` (git-ignored), and run:

   ```bash
   deploy/huggingface/push-space.sh <your-hf-username>
   ```

   The script pushes one commit of the current code with the Space's own `README.md` (the YAML
   block Hugging Face needs) and without the screenshots and icons (Hugging Face refuses binary
   files in a plain git push). The Space builds the same `Dockerfile`.

A free Space sleeps after a long quiet spell and wakes on the next visit, and its disk is wiped
on every restart, so uploaded sick-note letters do not survive — the rest of the data lives in
Neon.

**Simpler, for a demo only: no database account.** Skip step 1 and set `DB_CONNECTION=sqlite`
instead of `pgsql` and `DB_URL`. The entrypoint then creates an empty SQLite file in
`storage/` and seeds the demo company into it, so every restart starts from fresh demo data.
Nothing typed into the demo survives a restart, which is what a public demo wants.

### Any other host, step by step

The checklist below is what the code expects; `.env.example` has the same values ready to copy.

1. **The basics.** `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` with `https`,
   `LOG_LEVEL=warning` and `LOG_STACK=daily` (a failed query's message can hold names, so logs
   shouldn't be kept for ever). `php artisan key:generate` once; keep that `APP_KEY` safe, because
   NIKs, NPWPs and bank accounts are encrypted with it. Set `HRIS_BLIND_INDEX_KEY` and
   `PASSKEYS_USER_HANDLE_SECRET` once as well: both fall back to `APP_KEY`, and changing them
   later hides every NIK from the search (fix with `php artisan hris:rehash-nik`) and invalidates
   saved passkeys. In production, new passwords are also checked against the Have I Been Pwned
   list, so the server needs outbound HTTPS.
2. **Behind https.** Set `HRIS_TRUSTED_PROXIES` to the proxy in front of the app: `127.0.0.1`
   when only the local nginx reaches PHP, or `*` on a platform whose edge is the only way in
   (Render, Fly, Spaces). It is **empty by default**, because trusting every proxy lets a visitor
   choose their own IP and claim their request was https. Without it set, pages on an https site
   load their CSS and JS over http and the browser blocks them. Also set `SESSION_SECURE_COOKIE=true`.
   Every response carries `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` and
   `Permissions-Policy`, plus HSTS once the request really is https.
3. **Database and cache.** PostgreSQL 16+, then `php artisan migrate --force`. Sessions, cache and
   the queue use the database, so no Redis is needed.
4. **Files.** Leave letters are uploaded files: with `FILESYSTEM_DISK=local` they live in
   `storage/app/private` and disappear on a container redeploy, so use S3, R2 or Spaces
   (`FILESYSTEM_DISK=s3`) on a platform. `storage/` and `bootstrap/cache/` must be writable;
   PHP's `upload_max_filesize` and nginx's `client_max_body_size` need to be at least 5 MB.
5. **Mail.** `MAIL_MAILER=log` means nobody ever receives a password-reset link. Point it at a
   real SMTP service, or create logins with `php artisan hris:user` instead.
6. **The nightly job.** `php artisan hris:grant-leave` gives out annual leave on each work
   anniversary. One cron line runs it (and the demo reset) at the right time:
   `* * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1`.
7. **Build and cache.** `npm ci && npm run build`, then `php artisan config:cache route:cache
   view:cache` (or `optimize`). PHP needs `pdo_pgsql`, `zip` and `xmlwriter` (the Excel and
   Coretax files); check with `php -m` on the server, because some platform builders leave them out.
8. **A public demo.** Set `HRIS_DEMO=true` only with the fake demo data: it shows the shared
   logins on the login page, blocks changing their password, name, two-factor and passkeys, and
   lets `php artisan hris:demo-reset` put the data back every night. Never on a real company's
   install.
9. **Before and after each deploy.** `composer ci:check` (tests, PHPStan, Pint) and
   `composer audit` for known problems in the packages.
