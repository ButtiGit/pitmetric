# Beta Deployment with Coolify and Nixpacks

This guide covers PitMetric's beta environment. It deploys the Laravel application as one web process and now includes a small persistent public-upload area used by the Update Studio. Redis, queue workers and scheduler processes are still intentionally omitted.

## Local and beta environments

| Local development | Beta deployment |
| --- | --- |
| Uses the developer's local environment file and the existing local development workflow. | Uses Coolify-managed build and runtime variables; no environment file is copied into the image. |
| The current starter application uses SQLite by default. | Uses the separate MySQL 8 Coolify resource over the internal network. |
| Frontend development may use Vite's development server. | Nixpacks runs the existing `npm run build` command to generate production assets. |

Keep local credentials and beta secrets separate. Do not copy a local environment file to Coolify.

## Coolify architecture

```text
Internet
  -> Coolify HTTPS proxy
      -> PitMetric application container
          Nginx on port 80 -> PHP-FPM
          public root: /app/public
          Laravel fallback: /index.php
          persistent update media: /app/storage/app/public
      -> private Coolify network -> MySQL 8 resource
```

`nixpacks.toml` wraps the Nixpacks Laravel start process to append PHP settings, while retaining its prestart and starting only Nginx and PHP-FPM. Its conservative Nginx and PHP-FPM pool limits are intended for a beta application sharing a 2 vCPU / 4 GB server with Coolify and MySQL. There is deliberately no Supervisor configuration, Redis service, queue worker, or scheduler process.

## Coolify application setup

Create a non-static Application resource in the `beta` environment with the Git branch `main` and these settings:

- Build Pack: Nixpacks
- Base Directory: `/`
- Ports Exposes: `80`
- Health check path: `/up`

The committed `nixpacks.toml` supplies the web port, `/app/public` document root, `/index.php` fallback, production asset build, and process limits. Leave the deployment command empty: do not use `composer run setup`, `php artisan migrate`, or any worker command during image build.

Configure `NIXPACKS_NODE_VERSION` as a Coolify build variable before the first deployment. Use a supported Node 22 release: the checked-in Vite toolchain requires a newer Node release than Nixpacks' default Node 18.

## Required environment variable names

Store runtime variables in Coolify's encrypted environment-variable store. The lists below intentionally contain names only; do not commit values, credentials, or an application key.

| Purpose | Variable names |
| --- | --- |
| Application | `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL` |
| PitMetric publishing | `PITMETRIC_EDITOR_EMAILS` |
| Logging | `LOG_CHANNEL`, `LOG_LEVEL` |
| MySQL | `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` |
| Mail (Resend) | `MAIL_MAILER`, `RESEND_KEY`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` |
| Session and cache | `SESSION_DRIVER`, `SESSION_LIFETIME`, `SESSION_SECURE_COOKIE`, `SESSION_SAME_SITE`, `CACHE_STORE` |
| Queue | `QUEUE_CONNECTION` |
| Filesystem | `FILESYSTEM_DISK` |
| Nixpacks build | `NIXPACKS_NODE_VERSION` |

`PITMETRIC_EDITOR_EMAILS` is a comma-separated allow-list of account email addresses that may open `/studio/updates` and publish public development posts. Keep it restricted to trusted accounts; normal registered users receive a 403 response for those routes.

Use the Resend mail transport for beta: password-reset and email-verification messages must be deliverable. The application reads the Resend API key only from `RESEND_KEY`. `APP_URL` must match the HTTPS beta URL so that signed verification links are generated correctly. Until a queue worker is approved, configure `QUEUE_CONNECTION` for inline execution; a worker-backed connection would allow jobs to accumulate without being processed. Laravel's standard email-verification notification is synchronous and does not require a queue worker.

`PORT`, `NIXPACKS_PHP_ROOT_DIR`, and `NIXPACKS_PHP_FALLBACK_PATH` are defined in `nixpacks.toml`; they are not secrets and do not need duplicate Coolify entries.

## Persistent uploaded media

New Update Studio images are archived in the MySQL database in bounded chunks (not in disposable application containers). Public posts serve the archived bytes through their normal media route, while draft previews require editor access. Uploaded videos, legacy media that has not been archived, gallery photos/videos, operational documents and telemetry imports still require persistent filesystem storage.

In Coolify, configure two persistent volumes for the application:

- Due to legacy uploads and published videos: /app/storage/app/public
- Private gallery, documents and telemetry: /app/storage/app/private

**Before creating or changing mounts, copy any existing files out of the running container to a safe backup outside that container.** An empty volume may hide existing files; a redeploy can remove them. Restore the saved files to their matching mounts and verify permissions before continuing. Keep independent MySQL and volume backups.

After deploying the new code, apply migrations and secure existing uploads from the application terminal:

```sh
php artisan migrate --force --no-interaction
php artisan pitmetric:secure-uploads
```

The command is safe to rerun: it archives readable historical post images without removing the originals, moves gallery files to the private disk only after verifying the copy, and reports missing or unsupported data without pretending it recovered them. Restore any unavailable original files from backup and rerun. Previously lost files cannot be recreated from metadata alone.

The Nginx configuration denies legacy direct gallery URLs. New gallery media links expire after ten minutes and are checked against the live mobile token and membership. Document downloads use a separate signed, short-lived URL bound to the authenticated account and workspace. Do not mount the private disk under the web root.

Run `php artisan storage:link` if the legacy public storage symlink is missing. It is not required for the new archived images.

## MySQL internal networking

Create the MySQL 8 resource in the same Coolify destination as the application. Set `DB_HOST` to the resource's internal hostname or internal connection endpoint supplied by Coolify, not to the Hetzner host IP, `localhost`, or a public database address. Keep the MySQL port private and do not publish it to the Internet.

The application currently uses database-backed session and cache stores by default, so the first migration is required before normal authenticated beta use. The migrations also create queue-related tables, but no queue worker is started by this deployment.

## First deployment

1. Create and back up the MySQL resource, then create the Coolify application resource with the settings above.
2. Add the required variable names in Coolify. Generate `APP_KEY` securely and save it only as a Coolify secret. Add your trusted account email to `PITMETRIC_EDITOR_EMAILS` if you need Update Studio.
3. Configure the persistent `/app/storage/app/public` and `/app/storage/app/private` volumes. Back up and restore existing files before attaching new mounts.
4. Deploy from `main`. Confirm in the build log that dependency installation and `npm run build` complete, then confirm that Nginx and PHP-FPM start.
5. After the first container is healthy, open the Coolify terminal for that deployment and run:

   ```sh
   php artisan config:clear
   php artisan migrate --force --no-interaction
   php artisan pitmetric:secure-uploads
   php artisan storage:link
   sh bootstrap/operations/refresh-runtime-cache.sh
   php artisan pitmetric:mail-check
   ```

6. Check that the diagnostic output reports the expected effective values, the `resend` mailer and transport, a present key, the installed Resend SDK, and `CONFIG_CACHED=yes` after the runtime cache refresh. It never prints the key itself. Send a real transport check only to an address you control with `php artisan pitmetric:mail-check --send=test@example.com`.
7. Verify the `/up` health endpoint, HTTPS redirects, registration, login, password reset, email delivery, the email-verification link flow, and `/studio/updates` with an allowed editor account.
8. For later releases, run the migration command manually only when that release contains a migration. Take a MySQL backup first.

## Configuration cache changes

Do not depend on runtime secrets being available during the Nixpacks build or serialize runtime configuration and secrets into an image layer. The build therefore does not run migrations or cache Laravel configuration. After changing a Coolify runtime variable, redeploy and rebuild Laravel's production caches inside the new running container:

```sh
php artisan config:clear
sh bootstrap/operations/refresh-runtime-cache.sh
php artisan pitmetric:mail-check
```

The runtime cache script clears generated framework caches with `--except=cache`, preserving PitMetric's database-backed application cache. It caches configuration, events and routes individually, but leaves Blade/Livewire views to compile on demand because a full `optimize` caused HTTP 500 responses after a beta deployment. When invoked as root, the script restores ownership to the configured FPM user (nobody) only for `bootstrap/cache` and `storage/framework/views`; it never touches upload or backup volumes. Do not run `php artisan optimize` or `view:cache` in the running beta container. Verify login and authenticated routes after the refresh. For a config-only refresh, `php artisan config:clear` followed by `php artisan config:cache` is sufficient. If these commands are later automated as Coolify post-deployment commands, check their logs because the deployment can already be marked complete before a post-deployment failure is reported.

## Rollback basics

Use Coolify to redeploy the last known-good application deployment or a known-good commit from `main`. Check the health endpoint and authentication flow after the rollback.

Application-image rollback does not reverse database changes. Do not run `migrate:rollback` automatically. Before a release with migrations, verify forward compatibility and take a MySQL backup; restore or perform a planned database recovery only when the release's migration plan requires it.

## Security and operational notes

- Keep `APP_KEY`, database credentials, mail credentials and `PITMETRIC_EDITOR_EMAILS` in Coolify runtime configuration only. Never put secret values in Git, the image, logs, or a command history.
- Keep the update editor allow-list narrow. Public registration must never imply publishing access.
- Uploaded files are restricted to common image/video extensions and 50 MB at the Laravel layer. Web-server/PHP upload limits may be lower and should be raised deliberately rather than globally disabling limits.
- Disable debug output in beta, use the HTTPS beta URL for `APP_URL`, and keep secure session-cookie settings enabled. Test signed email-verification links after each proxy or domain change.
- Restrict Coolify and server administrative access, keep Ubuntu/Coolify images updated, and verify MySQL backups and restore procedures periodically.
- Expose the application through Coolify's HTTPS proxy only. Keep MySQL on the private Coolify network and never expose its port publicly.
- The application trusts Coolify's reverse proxy. Validate HTTPS redirects, secure cookies, and verification-link redirects behind the proxy before beta access is opened.
- Use only a sender address accepted by the Resend account. A Resend-provided testing sender is suitable only within its documented test restrictions; delivery to general beta users requires a verified sender domain. Do not invent or hardcode a domain in application code.
- Keep Coolify's public domain and `APP_URL` aligned. Previously issued absolute signed links remain bound to the hostname used when generated; rebuild the configuration cache and request a new link after changing domains.
- Start with the limits in `nixpacks.toml`, monitor PHP-FPM memory/CPU use and request latency, and adjust only from observed beta traffic.

### PHP-FPM and OPcache baseline

The pool retains eight maximum children, starts two, and recycles workers after 500 requests. Worker creation is capped at four per spawn cycle. `bootstrap/operations/php-performance.ini` reserves 192 MB of shared OPcache, including a 16 MB interned-string buffer, and allows 20,000 cached script entries; timestamp validation stays enabled and JIT stays disabled. The CLI cache stays disabled. Existing upload limits and the prestart, PHP-FPM and Nginx process composition are unchanged.

The startup wrapper discovers the effective scan path from Nix-wrapped PHP before appending the application configuration. The build checks that PHP and PHP-FPM load the intended settings and that Composer platform requirements remain satisfied. Leave the Start Command field in Coolify unset so the repository-defined command runs, and do not override `PHP_INI_SCAN_DIR`. In an independent container terminal, source the same wrapper before inspecting the FPM configuration without printing the entire PHP environment:

```sh
. /app/bootstrap/operations/php-performance.sh
php-fpm -i | grep -E '^opcache\.(enable|memory_consumption|interned_strings_buffer|max_accelerated_files|validate_timestamps|revalidate_freq|jit_buffer_size) =>'
```

This is a conservative starting configuration, not a measured capacity improvement. After deployment, compare normal and peak memory use (including MySQL and Coolify), latency and error rates in Pulse and Sentry before adjusting worker counts. Do not increase the pool simply because requests queue; investigate database and external-service latency first.


## Browser security policy (roadmap 1.15)

The application now enforces a Content-Security-Policy on HTML documents. The localized marketing site loads scripts only from its own origin; inline executable code and dynamic evaluation are not allowed there. Navigation between marketing and authentication pages must use a document navigation, not a Livewire client-side transition, so the destination policy takes effect.

The management, authentication, print and demo pages use the same baseline with temporary `'unsafe-inline'` and `'unsafe-eval'` script allowances. The current Livewire/Flux and Alpine expressions, existing inline handlers and simulator scripts require this compatibility profile. It is not a strict XSS mitigation. Do not enable Livewire's CSP-safe build globally until all inline scripts and Alpine expressions have been migrated and browser-tested. The public-site script restrictions must not be weakened to fix a management-page regression.

Both profiles deny objects and base URL overrides, restrict form submissions and framing to the application, allow frames only from the two supported video providers, and deny third-party scripts. Images and videos can load from HTTPS origins because editors can publish external media URLs. Do not use HTTP media links in production. Fonts can load from the application's origin and Bunny Fonts; the game development page can fetch circuit outlines from GitHub Raw. Vite's default loopback development origins are local-environment only.

Nginx supplies the compatibility CSP for static HTML without an upstream CSP, including the PWA, SysPilot and standalone game documents. Its connection allowlist includes the canonical PitMetric API, LibreWXR radar and GitHub Raw; it does not add a competing policy to Laravel responses. The service worker may hold older documents until the PWA updates.

After deployment, inspect the actual response headers for `/en`, `/login`, an authenticated page, `/mobile/`, `/syspilot/` and the games. Check browser console CSP violations, login, Livewire profile submission, form modals, published images and video embeds, PWA synchronization, the radar and offline reload. Test both supported locales and the real mobile browser. Keep the public/private upload volumes and database backup procedures in place; this release has no schema migration.

Reference: [Livewire 4 CSP-safe build and Alpine limitations](https://livewire.laravel.com/docs/4.x/csp).

## Public form bot protection (roadmap 1.16)

**Decision: defer third-party challenges until abuse or operational evidence justifies them.** Registration, login and password-reset requests are the relevant unauthenticated write surfaces. The public newsletter preference update requires login, unsubscription requires a signed URL, and locale selection does not send emails or create accounts. The mobile API already has per-IP registration/login limits.

Existing Fortify login (email + IP) and two-factor limits remain unchanged. The web registration and password-reset request endpoints now have independent ten-attempt-per-minute IP limits, including invalid attempts. They return HTTP 429 with Retry-After; ordinary page visits and other auth flows are not counted. This is a conservative first layer, not a replacement for distributed bot detection. Verify Coolify supplies reliable client IP addresses and the container is not directly reachable, as Laravel trusts its reverse proxy. Monitor 429 rates, registration/mail spikes, false positives behind shared IPs and actual abuse before adding a challenge.

If Cloudflare Turnstile is later approved, start with registration and password-reset requests in the web browser; avoid forcing a browser widget into the native/offline API. Use a managed widget restricted to approved production hostnames, a separate staging configuration, runtime-only secret key, and separate action labels. Require a fresh token for every protected submission, verify it server-side with Siteverify (including success, hostname and action), use short network timeouts, do not log secret or token, and handle expiry, replay, rejection and provider failure with a retryable user-visible error. Do not bypass verification on outage. Allow only the required Turnstile script/frame origin in CSP for the protected pages. Test keyboard, screen reader, mobile, provider outage, failed and duplicated tokens, and successful submission before activation. Review privacy notice, provider terms and data processing/transfer implications first. No widget, third-party challenge requests, credentials or new dependencies have been added in this release.

References: [Cloudflare Turnstile setup](https://developers.cloudflare.com/turnstile/get-started/), [server-side validation](https://developers.cloudflare.com/turnstile/get-started/server-side-validation/) and [CSP guidance](https://developers.cloudflare.com/turnstile/reference/content-security-policy/).

## OWASP ASVS 5.0.0 initial applicability and evidence review (roadmap 1.17)

Scope: Laravel web app/Studio and authentication, team database, mobile/PWA API, uploads, webhooks, public site, static documents and deployment configuration. The target for a multi-tenant application handling private team information should be a complete Level 2 review; this table is a **first applicability and repository evidence review**, not an assertion of Level 1 or Level 2 conformity. `Covered in tests` means selected behaviors have regression tests, not that every requirement in the chapter is satisfied. `Partial` means identified controls or gaps; `Production` needs operational evidence; `N/A candidate` requires confirmation that the relevant technology is absent. Reassess scope when introducing integrations or authentication mechanisms.

| ASVS 5.0.0 chapter / control | Initial status | Repository evidence and remaining work |
| --- | --- | --- |
| V1 Encoding and Sanitization | Partial | Blade escaping and privacy XSS regression in `PrivacyAndSecurityTest`. Review dynamic HTML sinks in the PWA, Studio mail, game scripts and every raw template/JavaScript sink before marking complete. |
| V2 Validation and Business Logic | Covered in tests / partial | `WorkspaceIsolationTest`, `TenantDatabaseIntegrityTest`, `MobileAppApiTest`, registration abuse-limit tests. Expand negative tests across all writes, imports, resource exhaustion and distributed automation. |
| V3 Web Frontend Security (3.4.1–3.4.3) | Partial / production | `SecureResponses`, `PrivacyAndSecurityTest`, browser CSP tests, nginx configuration. CSP enforced with restricted public scripts but legacy evaluation/inline allowance in the app; validate all production headers, HSTS scope, CORS allowlist and real browsers. |
| V4 API and Web Service | Covered in tests / partial | `MobileAppApiTest` verifies bearer protection, workspace authorization, expiry, idempotency and sync validation; `ResendWebhookTest` verifies webhook rejection and missing-secret failure. Review all endpoints, external requests/SSRF and rate/size limits. |
| V5 File Handling | Covered in tests / partial | `UpdateStudioTest` and `MobileAppApiTest` cover misleading upload types, archived draft privacy, signed gallery links and durable post images. Confirm malicious-file scanning (5.4.3), compressed-import limits, quotas, backups and private volume permissions. |
| V6 Authentication (6.1.1 anti-automation documentation) | Covered in tests / partial | Fortify and mobile login/MFA, registration, password reset and login-alert tests. Web registration/reset rate limits added; enforce MFA for privileged accounts, assess password policy, enumeration and distributed abuse; passkeys not yet deployed. |
| V7 Session Management | Covered in tests / production | `ConnectedDevicesTest`, session cookie configuration and `PrivacyAndSecurityTest`; verify actual Secure/HttpOnly/SameSite cookies, session lifetime/rotation and invalidation on production. |
| V8 Authorization | Covered in tests / partial | `WorkspaceIsolationTest`, `TenantDatabaseIntegrityTest`, `CoreDomainAccessTest` and mobile scope tests. Verify entire role/resource matrix including editor elevation, disabled memberships and cross-tenant access in each new endpoint. |
| V9 Self-contained Tokens | N/A candidate / partial | Mobile bearer tokens are opaque, not JWTs. Signed URLs are still security-sensitive and tested for expiry, scope and revocation. Inventory all token consumers and reassess if JWT/self-contained tokens are added. |
| V10 OAuth and OIDC | N/A candidate | No OAuth/OIDC login flow identified in the Fortify/mobile routes; reconfirm external integration inventory. |
| V11 Cryptography | Partial / production | Encrypted privacy payloads, password hashing, session encryption and token expiry/revocation. Review key generation, rotation, scope, storage and recovery procedures; do not expose secrets in evidence. |
| V12 Secure Communication | Production | HTTPS/HSTS is configured at the app layer; verify TLS certificates, redirects, proxy chain and private DB/FastF1 communication in Coolify, not just `APP_URL`. |
| V13 Configuration | Covered in tests / production | Locked dependency audits in CI, restricted PHP execution in nginx, debug and cookie readiness checks. Verify deployed PHP/container versions, secrets, cache, proxy trust, firewall, origin exposure, and patch cadence. |
| V14 Data Protection | Partial / production | Private gallery storage, signed links, encrypted privacy register, no-store sensitive responses and minimized access logs. Confirm retention, deletion, offline device data, backups, restore and operational access controls. |
| V15 Secure Coding and Architecture | Partial | Laravel policies, tenant constraints, locked dependency audits, PHPStan and test pipelines. Document current threat model and trust boundaries, review production services and every data flow. |
| V16 Security Logging and Error Handling | Partial / production | Login alerts, privacy history, minimized nginx access logs and security headers for errors. Complete redaction review (including error logs), alerting, auditable admin events, retention and incident-response exercise. |
| V17 WebRTC | N/A candidate | No WebRTC/TURN application identified; ordinary playback of stored or embedded video is not WebRTC. Confirm if the live-media architecture changes. |

Prioritize migration of remaining inline/evaluated scripts, privileged MFA enforcement, abuse monitoring, full upload/import and SSRF review, real backup restoration, security event coverage and production checks. Expand into a requirement-by-requirement Level 2 matrix with test evidence and accountable owners; any untested or inapplicable item must retain an explicit reason. A qualified independent review and authorized security testing are still needed.

Standard: [OWASP ASVS 5.0.0](https://asvs.owasp.org/). Requirement numbers above use version 5.0.0.

## Mobile dependency security and account/team security (roadmap 1.18–1.20)

The locked mobile dependency audit separately checks runtime and the complete dependency graph. The original audit had zero runtime findings and eleven build/development findings (two critical, three high, six moderate). The asset generator was upgraded to Capacitor Assets 4, with scoped transitive overrides for the HTML parser and archive library to reach patched releases without downgrading Capacitor or disabling audits. Both audit checks must remain successful; mobile/PWA builds and Android APK publishing use `npm ci` and the Android pipeline checks the lockfile before installing. Remove the overrides only when upstream dependencies allow safe versions without them. Verify generation of branded Android icons/splash and APK, and run iOS asset generation on a supported Mac before publishing an iOS build.

Laravel Fortify 1.45.0 resolves the two authentication advisories identified by the web dependency audit. The application login limiter now delegates to Fortify's account-aware throttle key, and password confirmation is throttled by Fortify. Composer also resolves the required Laravel Passkeys 0.3.1 dependency; this does not enable passkey authentication in the application. Keep the standard locked Composer and npm audits blocking the web CI workflow.

The account security page summarizes MFA and active sessions, retains the existing confirmed-password controls, and supports disconnecting all mobile tokens without affecting other accounts. Login history stores only successful browser and mobile cloud sign-ins after the authentication flow completes (including MFA where enabled). It records a coarse browser/platform label, not raw network addresses, raw user agents, arbitrary device names, credentials, or tokens. Existing sign-ins are not reconstructed. Each account sees only its own latest 50 events from the preceding 90 days. New sign-ins prune that account; configure the daily Laravel scheduler or periodically run `php artisan pitmetric:prune-login-history` to remove expired rows for inactive accounts as well. If the scheduler is not running, expired rows are hidden but remain until cleanup. Account deletion cascades to its login history.

Team managers and owners can inspect MFA readiness and the latest team security activity. MFA is recommended, not forced on all members by this release. Invitation and membership modifications are rate-limited and serialized within each workspace; demoting or suspending an inviter revokes that inviter's pending invitations in the current team only. The acceptance flow revalidates the issuer's current management authority, so an older valid signed URL cannot bypass loss of access. The security event view is scoped to the currently selected team, excludes raw IP and user agent metadata from new security audit events, and is not exposed to read-only members.

This release introduces the `account_login_events` table. Back up MySQL, deploy, run `php artisan migrate --force --no-interaction`, then rebuild the application caches as described above. Existing public/private upload storage and archived post media are unchanged. The login history panel remains usable during rollout if the migration has not yet been applied.

## Disaster recovery: off-site backups (roadmap 2.1–2.5)

**Local-only installation?** Skip this S3 configuration and follow [Local backups and Studio recovery portal](#local-backups-and-studio-recovery-portal-roadmap-2128) below.

The Data Hub export is portable workspace data, not a full service backup. A separate, one-shot runner in `bootstrap/operations` uses the MySQL 8 client and Restic 0.20.0 for encrypted, deduplicated backups. It does not change the web image, install Composer packages, expose a route, or start a process on deployment. The runner must be configured and scheduled on the Coolify host; until the first verified remote snapshot exists, disaster recovery is **not active**.

### 1. Prepare the destination and inputs

- Create a **private** S3-compatible bucket (prefer an external provider/location separate from the application server, with EU data-region and appropriate processing terms). Block public access. Give a dedicated credential access only to the backup bucket/prefix, including listing, reading, writing and deleting repository objects/locks. Enable versioning and, if supported, independent protected copies; do not expire live Restic objects with generic S3 lifecycle rules. Restic repository encryption does not protect against deletion by someone with the object-storage credentials.
- Obtain the HTTPS path-style endpoint, bucket name and region from the provider. Example repository syntax: `s3:https://s3.eu-central-1.amazonaws.com/my-private-bucket/pitmetric-production`. Use distinct repositories/credentials for staging and production. Never use production S3 keys for application uploads.
- On the Coolify host, inspect the current application mounts and MySQL network with `docker inspect <application-container>` / `docker inspect <mysql-container>` (review locally, not in chat; inspection may display secrets). Identify the host source paths corresponding exactly to `/app/storage/app/public` and `/app/storage/app/private`, the existing private network and the database hostname on that network. Verify mounted files actually exist before enabling backups. Never expose MySQL externally to make backup access work.
- Create a dedicated MySQL account restricted to the backup runner's network with `SELECT`, `SHOW VIEW`, and `TRIGGER` on the PitMetric schema. Do not use the application or root credentials. The backup covers the application tables and triggers, not external services, server users/grants, stored procedures or scheduled database events (none are defined in the current migrations). If those are introduced, extend and retest the dump scope. Enable verified MySQL TLS where supported; otherwise restrict the connection to the private network.

### 2. Configure the separate runner

Clone/check out a reviewed release of this repository on the Coolify host, outside the application web root. The following example uses the provided Docker Compose runner on a Linux AMD64 host. Use the actual numeric UID/GID that can read both upload volumes (inspect file ownership). Make `/etc/pitmetric-backup/secrets` and `/var/lib/pitmetric-backup` inaccessible to other users (0700), owned by that runner UID; create the latter on a filesystem protected by encryption at rest if possible, with enough free space for the uncompressed SQL dump. Secret files must be owned by that UID with mode 0600. The SQL dump is temporarily plaintext there and removed after each run; a hard interruption can leave it until the next backup, so protect this working directory. Do not use the public or private application volumes for the working directory.

Create `/etc/pitmetric-backup/compose.env` on the host (mode 0600), not in this checkout, substituting only actual non-secret settings:

```dotenv
BACKUP_UID=65534
BACKUP_GID=65534
BACKUP_REPOSITORY=s3:https://<s3-endpoint>/<private-bucket>/pitmetric-production
BACKUP_REGION=<bucket-region>
BACKUP_HOST=pitmetric-production
BACKUP_DATABASE=<database-name>
BACKUP_PUBLIC_PATH=<actual-host-public-volume-source>
BACKUP_PRIVATE_PATH=<actual-host-private-volume-source>
BACKUP_SECRET_PATH=/etc/pitmetric-backup/secrets
BACKUP_WORK_PATH=/var/lib/pitmetric-backup
BACKUP_NETWORK=<existing-private-mysql-network>
```

In the secret directory, create `mysql.cnf` with `[client]`, `host`, `port=3306`, `user` and `password` set to the dedicated backup account; if using TLS add the appropriate `ssl-mode` and CA settings. Create `aws-credentials` in standard AWS shared credentials format (`[default]`, `aws_access_key_id`, `aws_secret_access_key`, optional `aws_session_token`). Create `restic-password` with a strong independently generated password, not `APP_KEY`. Keep a secure offline recovery copy of the Restic password, database access procedure, the original Laravel `APP_KEY` (and previous keys if used), deployment variables, and deployed Git revision. Those secrets are intentionally not included in the repository snapshot; losing them can prevent decryption/recovery. Never paste these files into issues, chat, logs, or Git.

From the reviewed checkout:

```sh
export BACKUP_COMPOSE=/absolute/path/to/pitmetric/bootstrap/operations/compose.yaml
# Validate configuration and build the dedicated runner.
docker compose --env-file /etc/pitmetric-backup/compose.env -f "$BACKUP_COMPOSE" config --quiet
docker compose --env-file /etc/pitmetric-backup/compose.env -f "$BACKUP_COMPOSE" build backup
# Initialize ONLY a confirmed new, empty repository (one time).
docker compose --env-file /etc/pitmetric-backup/compose.env -f "$BACKUP_COMPOSE" run --rm --entrypoint restic backup --no-cache init
# First run and verification.
docker compose --env-file /etc/pitmetric-backup/compose.env -f "$BACKUP_COMPOSE" run --rm backup backup
docker compose --env-file /etc/pitmetric-backup/compose.env -f "$BACKUP_COMPOSE" run --rm backup check
docker compose --env-file /etc/pitmetric-backup/compose.env -f "$BACKUP_COMPOSE" run --rm --entrypoint restic backup --no-cache snapshots --host pitmetric-production --tag pitmetric-complete
```

### 3. Automate only after the first successful backup

Use the host's cron (or equivalent external scheduler), with absolute paths and one runner per production repository. Example entries in the host operator's crontab, using the actual checkout location; times follow the host timezone:

```cron
15 2 * * * /usr/bin/docker compose --env-file /etc/pitmetric-backup/compose.env -f /absolute/path/to/pitmetric/bootstrap/operations/compose.yaml run --rm backup backup
30 4 * * 0 /usr/bin/docker compose --env-file /etc/pitmetric-backup/compose.env -f /absolute/path/to/pitmetric/bootstrap/operations/compose.yaml run --rm backup check
```

Configure cron failure notification and an external missed-backup check; inspect the restricted `last-run.log` after any error (replaced each run, may contain file names). The runner exits non-zero on dump, snapshot, or verification failure, rejects overlapping runs with a filesystem lock, and only tags a successful verified snapshot `pitmetric-complete`. A failed/incomplete snapshot may retain the `pitmetric-pending` tag; inspect it manually, never use it for recovery. No bucket or credentials are provisioned automatically. Verify the cron job actually runs after reboot and host/volume changes.

Retention defaults: seven daily, four weekly, three monthly snapshots and at least the two most recent complete snapshots (calendar periods with available snapshots, not an absolute deletion deadline). Review the plan before enabling pruning:

```sh
docker compose --env-file /etc/pitmetric-backup/compose.env -f "$BACKUP_COMPOSE" run --rm backup retention-plan
# Review /var/lib/pitmetric-backup/last-run.log first. Explicitly approve the policy before scheduling:
docker compose --env-file /etc/pitmetric-backup/compose.env -f "$BACKUP_COMPOSE" run --rm backup retention-apply
```

Only complete snapshots matching the stable environment host are eligible for retention. Apply runs a full data integrity check first and another structural check after pruning. Schedule retention weekly only after reviewing the plan and testing restoration. Pending snapshots are excluded from automatic deletion; investigate and clean them up manually to avoid indefinite storage growth. Verify provider versioning/immutable-copy retention separately against the agreed privacy policy and costs.

### 4. Recovery boundaries and next gate (2.6)

A successful daily snapshot includes the entire application MySQL database (including archived post images) plus both upload volumes. The InnoDB dump is transactional, but the live file reads and database transaction are not one atomic cross-system snapshot. Schedule outside race activity, avoid schema changes and simultaneous deployments; for a recovery-critical pre-deploy copy, pause all application/mobile/background writes until the backup finishes. The initial proposed recovery-point target is one successful daily backup (up to 24 hours data loss; longer on failures). Do not promise a recovery time until measured.

For the first restore drill, use a separate isolated environment, the same deployed Git revision and compatible PHP/MySQL versions. Select an explicit `pitmetric-complete` snapshot ID, restore to a new empty directory with `restic restore <id> --target <isolated-directory> --verify`, locate `/work/database.sql` and `/sources/public` and `/sources/private` inside that directory, import the dump into an empty **staging** schema and restore both volumes there. Never run this procedure against production; do not reuse production email, push/webhook, or external integration endpoints. Restore the original app encryption keys securely to decrypt existing data, revoke recovered sessions/tokens before permitting access, and check workspace isolation, login, records, public media, private downloads and telemetry. Record elapsed time, missing-file checks, sample counts and results. An actual restore from the external bucket is mandatory before marking 2.6 complete; CI fixtures do not replace it.

References: [Restic S3 setup](https://restic.readthedocs.io/en/stable/030_preparing_a_new_repo.html), [integrity checks](https://restic.readthedocs.io/en/stable/045_working_with_repos.html), [retention](https://restic.readthedocs.io/en/stable/060_forget.html), [MySQL dump options](https://dev.mysql.com/doc/refman/8.4/en/mysqldump.html).

## Local backups and Studio recovery portal (roadmap 2.1–2.8)

For installations without an external storage provider, use `bootstrap/operations/compose.local.yaml` **instead of** the S3 Compose configuration above. Restic still encrypts and deduplicates all snapshots locally. This is not off-site disaster recovery: disk failure, server loss, destructive administrative access, or ransomware can destroy both the application and its backups. Download encrypted portable copies regularly to a separate device, and keep the Restic password and original application key outside this host. The S3 runner remains optional for a future migration.

### Configure the local backup runner and Studio

1. Follow the earlier instructions for identifying the two persistent upload mounts, private MySQL network, UID/GID and dedicated read-only MySQL backup user. Create `/etc/pitmetric-backup/secrets/mysql.cnf` and `/etc/pitmetric-backup/secrets/restic-password` as described above; AWS credentials are not required. Never modify/recreate existing application upload volumes.
2. Create three separate persistent host directories: `/var/lib/pitmetric-backup/repository`, `/var/lib/pitmetric-backup/work`, `/var/lib/pitmetric-backup/exchange`. Set them to mode 0700 owned by the numeric upload owner UID/GID. Prefer a separate physical disk if available, or configure a disk quota/monitoring to protect MySQL from disk exhaustion. The world/group must not have access. The temporary SQL dump in `work` is not encrypted at rest by Restic until the snapshot is written; protect that directory.
3. In `/etc/pitmetric-backup/compose.env`, use the same `BACKUP_UID`, `BACKUP_GID`, `BACKUP_HOST`, `BACKUP_DATABASE`, `BACKUP_PUBLIC_PATH`, `BACKUP_PRIVATE_PATH`, `BACKUP_SECRET_PATH`, and `BACKUP_NETWORK` as above, but use `BACKUP_WORK_PATH=/var/lib/pitmetric-backup/work`, `BACKUP_REPOSITORY_PATH=/var/lib/pitmetric-backup/repository`, `BACKUP_EXCHANGE_PATH=/var/lib/pitmetric-backup/exchange`. No `BACKUP_REGION`, bucket, or AWS credentials are needed. Do not mount the repository or secrets in the web application.
4. In Coolify > PitMetric > Persistent Storage, add a bind mount from the **exchange directory only** to `/app/storage/backup-exchange`. Set `PITMETRIC_BACKUP_ADMIN_EMAILS` to the explicitly authorized Studio administrator email addresses (also in `PITMETRIC_EDITOR_EMAILS`). Confirm 2FA on those accounts, sign out and back in, then redeploy. The backup page is hidden for other editors and requires recent password confirmation on every route. No credentials enter Laravel. Do not place the exchange inside public storage or the customer private upload disk.
   The checked-in Nixpacks prestart overrides the upstream recursive permission widening so the dedicated exchange is excluded. On startup it checks the exact default bind mount in Linux mount information, restores owner `nobody` (using the container's numeric UID/GID) and mode 0700 on the exchange root, and restores 0600 on its existing directly contained regular files. It does not create missing mounts, follow links, modify multiply-linked files, recurse through subdirectories, or touch the backup repository/credentials. Custom exchange paths require manual permission management. Keep the default start command in Coolify so this prestart runs. Check runtime logs for `PitMetric backup exchange: ready` after redeploy; the UI now explains missing, insecure, overlapping or unwritable storage separately.
5. On the host, from the reviewed checkout:

```sh
export BACKUP_COMPOSE=/absolute/path/to/pitmetric/bootstrap/operations/compose.local.yaml
# Validate and build; initialize ONLY the first time, in a new empty local repository.
docker compose --env-file /etc/pitmetric-backup/compose.env -f "$BACKUP_COMPOSE" config --quiet
docker compose --env-file /etc/pitmetric-backup/compose.env -f "$BACKUP_COMPOSE" build backup
docker compose --env-file /etc/pitmetric-backup/compose.env -f "$BACKUP_COMPOSE" run --rm --entrypoint restic backup --no-cache init
docker compose --env-file /etc/pitmetric-backup/compose.env -f "$BACKUP_COMPOSE" run --rm backup backup
docker compose --env-file /etc/pitmetric-backup/compose.env -f "$BACKUP_COMPOSE" run --rm backup check
docker compose --env-file /etc/pitmetric-backup/compose.env -f "$BACKUP_COMPOSE" run --rm backup portal
```

6. In the host operator's crontab, add the following using the absolute checkout path (server timezone). These are separate from the web server and use a shared operations lock. The `portal` task processes one queued operator request or refreshes inventory. A collision with a running backup is harmless; the next tick retries.

```cron
* * * * * /usr/bin/docker compose --env-file /etc/pitmetric-backup/compose.env -f /absolute/path/to/pitmetric/bootstrap/operations/compose.local.yaml run --rm backup portal
15 2 * * * /usr/bin/docker compose --env-file /etc/pitmetric-backup/compose.env -f /absolute/path/to/pitmetric/bootstrap/operations/compose.local.yaml run --rm backup backup --wait 600
30 4 * * 0 /usr/bin/docker compose --env-file /etc/pitmetric-backup/compose.env -f /absolute/path/to/pitmetric/bootstrap/operations/compose.local.yaml run --rm backup check --wait 600
```

Use `retention-plan` and verify the result before setting up the weekly `retention-apply` cron; schedule it outside backup time. Review storage consumption and failures. The inventory updates on the next portal tick. The Studio page (`/studio/backups`) supports creating a local snapshot, choosing a complete snapshot to prepare a portable encrypted `.tar`, downloading it, and uploading it again in 8 MiB chunks for isolated integrity verification. The page shows pending/running/failed and verified copies; refresh to see progress. The server keeps up to four portable archives, each at most 2 GiB, for seven days; these transit archives are separate from the local snapshot retention policy. The host operator can remove a downloaded archive and its metadata when no operation/download is active to free a slot. Expired archives/abandoned transfers are cleaned by the portal runner. Large backups still exist in Restic but require exporting via Restic CLI directly to an external drive; the UI cap intentionally protects pilot-server capacity. Uploaded archives are authenticated using the existing Restic password and matched to the installation and expected snapshot paths, never extracted over application files or imported into the live database. Transfer limit does not raise global PHP upload limits.

### Staging and rollback gates (2.6–2.8)

- Create a dedicated Coolify staging environment, application and MySQL resource on an isolated network with separate persistent public/private mounts. Use `APP_ENV=staging`, `APP_DEBUG=false`, a distinct HTTPS staging hostname and cookie scope. Restrict its access to trusted operators (for example via VPN/access control at the proxy). Never attach production volumes, the production exchange, or production database credentials to staging.
- Set staging `MAIL_MAILER=log`, keep external Resend, webhook, F1, push and other integration credentials absent; isolate outbound access for the restore exercise. Disable scheduler and workers until credentials and restored tokens have been reviewed. Do not expose a clone containing customer data publicly. For the actual restore drill, safely unpack a trusted portable archive into a new isolated directory, verify `restic check --read-data`, restore its explicit complete snapshot with `restic restore <snapshot-id> --target <new-empty-directory> --verify`, and import `/work/database.sql` into the empty **staging** schema only. Copy `/sources/public` and `/sources/private` into the corresponding staging mounts. Keep recovered app keys securely, revoke recovered tokens/sessions and review user access before use. Record elapsed time, sample row counts, media hashes, authentication and isolation checks; the CI's fixture restore is not a production restore.
- Before each production release with schema changes, record the deployed commit, take a complete verified snapshot during a write-free window, test the candidate in staging and check compatibility of the rollback version with the resulting schema. Roll back the application to a known-good release only if schema-compatible. Never automatically run destructive migration rollback or SQL restore on production. If restoration is unavoidable, stop all writes and queue workers, preserve the current affected database and volumes for recovery, authorize downtime and verify the restoration procedure in staging, then restore coordinated database and files. Document the incident and verify health, authorization, files and data before reopening.

## Laravel Scheduler and queue worker (2.9–2.10)

The web process stays Nginx/PHP-FPM only. Configure the following under Coolify > PitMetric > Scheduled Tasks (not in the build command). Run as the application runtime user, from `/app`. Choose the application container, enable shell execution and review the first execution output. Coolify's scheduler uses the server timezone and prevents overlapping executions of the same task.

| Task | Frequency | Command | Timeout |
| --- | --- | --- | --- |
| Laravel scheduler | `* * * * *` | `cd /app && php artisan schedule:run --no-interaction` | 120 seconds |
| Database queue drain | `* * * * *` | `cd /app && php artisan queue:work database --queue=default --stop-when-empty --max-time=45 --timeout=30 --tries=3 --no-interaction` | 120 seconds |

Before enabling the queue drain, make sure migrations are current and configure `QUEUE_CONNECTION=database`, `DB_QUEUE_RETRY_AFTER=90` (must exceed the longest job timeout), and shared `CACHE_STORE=database`. Do not run competing workers for this pilot. This is a bounded polling worker, not a continuously running Supervisor daemon; telemetry imports define a 60-second per-job timeout, so retain the 90-second retry interval and the 120-second Coolify task timeout (the 45-second drain limit is checked between jobs). Large recordings that exceed this limit should be split before retrying. Do not lower DB_QUEUE_RETRY_AFTER to 60 seconds or less. Existing explicitly deferred login alerts retain their connection. The scheduler records a heartbeat every minute and enqueues a unique queue heartbeat every five minutes only for the database connection. In Studio > Checks and analytics run the site checks; scheduler and queue status report actual recent heartbeats, not merely configured environment variables. A missing heartbeat or skipped Coolify task needs investigation. The server-side tasks require manual creation and activation; deploying this code alone does not start them.

The same Laravel scheduler generates operational alerts for active workspace members every five minutes. Dashboard and Control Center visits no longer generate alerts. If the scheduler stops, new alerts are delayed until it resumes. To run an immediate check, execute `php artisan pitmetric:generate-operational-alerts --no-interaction` in the application container; repeated runs do not recreate notifications for the same recipient and deadline. No additional scheduled task or worker is needed.

## Error tracking and availability (2.11–2.12)

### Sentry (optional, opt-in)

The official Sentry Laravel SDK is installed, but events are not sent without a configured `SENTRY_LARAVEL_DSN`. Create a Laravel project in a Sentry installation (for hosted Sentry, choose the appropriate data region and review contractual/privacy terms before enabling). Set the project DSN in Coolify's **runtime** environment variables and optionally set `SENTRY_RELEASE` to the deployed Git revision. Do not commit the DSN or use production DSNs in staging or CI. Redeploy after setting these values. To disable error reporting, remove the DSN and redeploy.

Only exception class, sanitized application source file/line locations, environment, release and SDK metadata are retained for error grouping. Raw exception messages (including SQL), requests, credentials, cookies, user data, breadcrumbs, original context and frame arguments are not transmitted. Messages without an exception are dropped; logs, metrics, tracing, profiling and Sentry cron monitoring are disabled. Keep protected Laravel logs for the complete details; these privacy-minimized Sentry events are intentionally not a substitute for full local logs.

To verify from the production application terminal, run `php artisan pitmetric:sentry-test` and confirm the returned event ID in Sentry. This custom command uses the privacy-filtered client; do not use the vendor's `sentry:test` command, which creates a separate test client. Studio > Checks and analytics reports whether a DSN is configured, not whether an event was successfully delivered.

### Uptime Kuma (local, no subscription required)

Use the separate `bootstrap/operations/compose.monitoring.yaml` on a host with Docker Compose. It binds the administration UI only to loopback, uses a persistent data volume, and does not mount the Docker socket or any PitMetric data. Review the pinned image release and architecture compatibility before deployment. From the reviewed repository checkout on the host:

```sh
docker compose -f bootstrap/operations/compose.monitoring.yaml config --quiet
docker compose -f bootstrap/operations/compose.monitoring.yaml up -d
```

Open an SSH tunnel from an authorized workstation using `ssh -L 3001:127.0.0.1:3001 <server-user>@<server-host>`, then open `http://localhost:3001`. Create an administrator and enable 2FA. Alternatively, deploy the supported Uptime Kuma Coolify service as a **separate** resource, keep its dashboard behind VPN/administrative access control and HTTPS, and do not expose ports or the Docker socket publicly. Do not point the monitor at logged-in pages or provide PitMetric cookies/tokens.

Add HTTP(S) monitors with 60-second checks, a 10-second timeout, two retries (30-second retry interval) and only successful HTTP response codes. Use the actual environment's HTTPS hostname:

| Monitor | URL | Expected |
| --- | --- | --- |
| App boot / liveness | `https://pitmetric.it/up` | HTTP 200 |
| Database and cache readiness | `https://pitmetric.it/health/ready` | HTTP 200; JSON `{"status":"ok"}` |
| Public site | `https://pitmetric.it/it` | Successful HTTP response |

Readiness performs a read-only database probe and cache lookup; it sends only a generic HTTP 503 with `{"status":"unavailable"}` on failure, never dependency names, exception details, credentials or customer data. It requires no session and forbids caching. Liveness stays separate so a DB outage does not trigger unnecessary process restarts. Scheduler, queue and backup freshness must be checked separately. Do not use a dashboard URL or privileged operation as a health check. Avoid public page monitors on high frequency to minimize artificial traffic in analytics; use the two health routes for frequent checks.

Configure an alert destination of your choice in Kuma and test a controlled failed monitor before relying on alerts. Same-host monitoring cannot detect a total host/network failure from outside; a second independent monitoring location is needed for that coverage. Do not publish an internal status page by default. Keep the Kuma volume backed up independently and review image updates regularly.

## Studio infrastructure status (2.13)

Open Studio > Checks and analytics > Infrastructure for local read-only checks refreshed at page load: database, cache, storage permissions, scheduler heartbeat (3 minutes), database queue heartbeat (15 minutes), local backup runner catalog (10 minutes) and complete snapshot freshness (26 hours for a daily backup schedule), Sentry configuration and the readiness route. The same checks are included in the saved site diagnostic report. No archive IDs, file paths, DSNs or customer information appear in this summary, and archive actions are still restricted to authorized backup administrators. A configured Sentry DSN and registered readiness route do not confirm external delivery or availability; the backup catalog is not proof of a successful restore.

## Automatic infrastructure alerts (2.14)

Apply the deployment migrations before activation. In Coolify > PitMetric > Scheduled Tasks, add a **separate** task (not a Laravel scheduler or queue job) with frequency `*/5 * * * *`, a 120-second timeout and run as the PHP-FPM application user (`nobody` in the default Nixpacks image) so storage permission checks reflect the web process. Command:

```sh
cd /app && php artisan pitmetric:infrastructure-check --no-interaction
```

This task checks the database, cache, storage permissions, scheduler, queue, backup freshness and availability route. Two observations of a problem or recovery, at least 4 minutes and at most 15 minutes apart, confirm a transition. A continued warning/error produces no duplicate incident. The Studio infrastructure section shows active confirmed incidents, the last automated run, the latest 20 transitions and mail transport status. Event history expires after 90 days. The local monitor cannot write incident records when MySQL is unavailable or alert during a host/Coolify outage. Configure a separate external Uptime Kuma monitor for those failures; Sentry configuration is intentionally not an alertable incident.

Email is opt-in: set `PITMETRIC_INFRA_ALERT_EMAIL` to an exact address already in `PITMETRIC_EDITOR_EMAILS`, retain the existing `MAIL_MAILER=resend` or `smtp` setup, and redeploy. Without a valid recipient/transport, incidents are still recorded but no mail is sent. No recipient is sent in email contents or exposed by the UI. Each run submits a bounded digest of up to 20 transitions synchronously from the independent command, not the queue under surveillance. Delivery exceptions are retried up to three total attempts, 15 minutes apart; an interrupted submission is marked uncertain instead of re-sending blindly. Transport acceptance is not evidence of inbox delivery. For a test with no incident state changes, run:

```sh
cd /app && php artisan pitmetric:infrastructure-check --test-email --no-interaction
```

Verify receipt in the operator inbox. Keep the recipient empty in staging. No public alert endpoint or automatic recovery/destructive operation is introduced.

## Local performance monitoring — Laravel Pulse (3.1)

Pulse uses the existing database and cache. No external monitoring account, Redis instance or new volume is required. Take a verified backup and apply migrations during deployment. To opt in, set the runtime variable `PULSE_ENABLED=true` in Coolify and redeploy. Leave it false (default) in environments that should not collect measurements. Reuse the existing Laravel scheduler configured above: it runs `pulse:check --once` every minute and trims Pulse data daily at 04:20. Do not start a second continuous Pulse daemon. The following manual smoke check collects one snapshot:

```sh
cd /app && php artisan pulse:check --once --no-interaction
```

Open Studio > Performance (Pulse), or navigate to `/studio/performance`. Access requires a verified editor whose email is also in `PITMETRIC_BACKUP_ADMIN_EMAILS`, confirmed two-factor authentication and recent password confirmation. This reuses the already privileged infrastructure allowlist rather than automatically allowing every editor.

The dashboard monitors CPU, memory, disk, queue activity, jobs taking at least 1 second, HTTP requests taking at least 1 second, and queries taking at least 250 ms. Requests use registered route templates; queries use an application-keyed fingerprint and application source location where available, not SQL or query bindings. User activity, cache keys, outgoing requests and exception data are excluded. Queue names and job class names are technical identifiers; do not embed personal data in them. CPU, memory and storage reflect what the container can see, not necessarily its resource quotas. The fixed server label assumes a single pilot web replica. Counts and durations reflect observed slow events, not full traffic or an end-to-end performance benchmark.

Pulse retains approximately seven days of metrics, with a daily cleanup; historical encrypted database backups follow their own retention. Setting `PULSE_ENABLED=false` and redeploying stops new collection while the authorized dashboard and cleanup remain available. Direct database ingestion avoids an additional worker but has some overhead; review the data volume and database load after activation before raising collection frequency or enabling more recorders. Pulse is not a substitute for Sentry, uptime checks, or an external monitor.

## References

- [Coolify Laravel deployment guide](https://coolify.io/docs/applications/laravel)
- [Nixpacks PHP provider](https://nixpacks.com/docs/providers/php)
- [Nixpacks configuration file reference](https://nixpacks.com/docs/configuration/file)
