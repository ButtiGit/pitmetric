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

`nixpacks.toml` retains the Nixpacks Laravel start process, which starts only Nginx and PHP-FPM. Its conservative Nginx and PHP-FPM pool limits are intended for a beta application sharing a 2 vCPU / 4 GB server with Coolify and MySQL. There is deliberately no Supervisor configuration, Redis service, queue worker, or scheduler process.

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
   php artisan optimize:clear --except=cache
   php artisan optimize
   php artisan pitmetric:mail-check
   ```

6. Check that the diagnostic output reports the expected effective values, the `resend` mailer and transport, a present key, the installed Resend SDK, and `CONFIG_CACHED=yes` after `optimize`. It never prints the key itself. Send a real transport check only to an address you control with `php artisan pitmetric:mail-check --send=test@example.com`.
7. Verify the `/up` health endpoint, HTTPS redirects, registration, login, password reset, email delivery, the email-verification link flow, and `/studio/updates` with an allowed editor account.
8. For later releases, run the migration command manually only when that release contains a migration. Take a MySQL backup first.

## Configuration cache changes

Do not depend on runtime secrets being available during the Nixpacks build or serialize runtime configuration and secrets into an image layer. The build therefore does not run migrations or cache Laravel configuration. After changing a Coolify runtime variable, redeploy and rebuild Laravel's production caches inside the new running container:

```sh
php artisan config:clear
php artisan optimize:clear --except=cache
php artisan optimize
php artisan pitmetric:mail-check
```

The `--except=cache` option deliberately avoids flushing PitMetric's database-backed application cache. For a config-only refresh, `php artisan config:clear` followed by `php artisan config:cache` is sufficient. If these commands are later automated as Coolify post-deployment commands, check their logs because the deployment can already be marked complete before a post-deployment failure is reported.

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

## Encrypted disaster-recovery backup runner (roadmap 2.1–2.5)

The backup runner is a **separate resource**, not a change to the Laravel web image, filesystem disks, existing persistent mounts, or MySQL deployment. It does not publish ports, run migrations, or mount the Docker socket. It mounts the existing public and private upload directories read-only, makes one transactional MySQL logical dump, and sends the dump, both media trees and an encrypted recovery manifest into a Restic repository. A backup is marked `pitmetric-complete` only after a successful upload, a read-back SHA-256 comparison of the dump and a repository consistency check; a partial/failed snapshot is not promoted. An exclusive work-directory lock prevents overlapping operations by that runner. A full `verify` operation reads and authenticates all repository data.

The logical dump is consistent for transactional InnoDB tables; files and SQL are not a single atomic cross-service snapshot. Avoid schema alterations during dumps and arrange a quiet window or explicitly pause writes for a strictly consistent recovery point. Do not automatically put the live application in maintenance mode. Archived post images stored in MySQL are included in the database dump; old post media, videos, documents, gallery uploads and telemetry files are included via the two media mounts.

### Provision once in Coolify

1. Create a **private off-server S3-compatible bucket** (no public access) and a scoped service credential for its dedicated PitMetric backup prefix. Use HTTPS and a distinct repository/prefix for each environment. Restic encrypts data before upload; S3 server-side encryption is additional defense, not a substitute. Retention deletion requires bucket delete permissions; review versioning/object-lock rules and storage costs separately. Never enable deletion credentials on an unrelated bucket.
2. On the server running the web and database resources, inspect their existing mounts and the MySQL container's attached private networks. Use the actual host mount sources and the common private network, not guessed names. An administrator can obtain only mount/network metadata without printing secrets:

   ```sh
   docker inspect --format '{{range .Mounts}}{{println .Destination .Source}}{{end}}' <web-container>
   docker inspect --format '{{range $name, $network := .NetworkSettings.Networks}}{{println $name}}{{end}}' <mysql-container>
   ```

   Find the sources mapped to `/app/storage/app/public` and `/app/storage/app/private`. Do not create replacement mounts or expose MySQL to the Internet. If either path is not a persistent mount, resolve that before enabling the runner. The Compose configuration fails rather than implicitly creating a missing source directory.
3. Create two dedicated directories **outside** the media volumes: a private work directory and a private secrets directory. The dedicated runner UID/GID must own the work directory (0700) and the secret files (0400 or 0600) and be able to read both existing media trees. Use minimum necessary group/ACL access; do not make private media world-readable or recursively change live-volume ownership. Put the work directory on an encrypted filesystem or suitable private temporary volume with capacity for the SQL dump and Restic cache. A normal failure or completion removes the temporary dump; after an abrupt container or host outage, inspect and securely clean abandoned `run-*` directories only when no backup process is running. Keep logs restricted.
4. Save the independently generated, high-entropy Restic password as `restic-password` in the secrets directory; store a second copy securely off-server. Also escrow the actual Laravel `APP_KEY`, database credentials and required deployment secrets separately in a password vault; this runner deliberately never archives the application environment. Without the matching application key, encrypted application data cannot be recovered.
5. In the same secrets directory, create `mysql.cnf` (owned by the runner, mode 0600) with a dedicated least-privilege backup account. The following are placeholders, not actual credentials:

   ```ini
   [client]
   host=INTERNAL_MYSQL_HOST
   port=3306
   user=BACKUP_ACCOUNT
   password=BACKUP_ACCOUNT_PASSWORD
   ```

   Grant the account only the permissions needed to dump the selected schema (including SELECT, SHOW VIEW, TRIGGER, EVENT and permissions to read routine definitions where applicable). The runner uses `--single-transaction`, `--no-tablespaces` and disables GTID purging; check the MySQL-version-specific privileges and confirm the dump succeeds. Keep the port private and use verified database TLS where available.
6. In Coolify, create a **new Docker Compose resource** on the same server, from this repository's `main`, using `app/Console/backup.compose.yml` as its compose file. Do not assign a public domain. The separate Dockerfile installs MySQL client, Python and Restic for the backup service only. Set these resource variables (do not add them to the production Laravel environment or Git):

   | Variable | Value |
   | --- | --- |
   | `RESTIC_REPOSITORY` | `s3:https://YOUR-S3-ENDPOINT/YOUR-BUCKET/pitmetric-prod` |
   | `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION` | S3 credential and provider region, in Coolify's secret store |
   | `PITMETRIC_BACKUP_HOST` | Stable identifier, e.g. `pitmetric-prod` |
   | `PITMETRIC_DATABASE` | Actual PitMetric schema name |
   | `PITMETRIC_BACKUP_UID`, `PITMETRIC_BACKUP_GID` | Numeric runner identity with access described above |
   | `PITMETRIC_PUBLIC_HOST_DIR`, `PITMETRIC_PRIVATE_HOST_DIR` | Exact existing mount source paths on the server |
   | `PITMETRIC_BACKUP_SECRETS_DIR` | Host directory containing the two private secret files |
   | `PITMETRIC_BACKUP_WORK_HOST_DIR` | Dedicated private host work directory |
   | `PITMETRIC_BACKUP_NETWORK` | Existing internal network accessible by MySQL |
   | `PITMETRIC_BACKUP_KEEP_DAILY`, `PITMETRIC_BACKUP_KEEP_WEEKLY`, `PITMETRIC_BACKUP_KEEP_MONTHLY` | Default 7, 4, 6 respectively; adjust to the actual storage budget |
   | `PITMETRIC_BACKUP_ENABLE_RETENTION` | Leave 0 initially; deletion is opt-in |

   Deploy only this backup resource. Confirm it has no published port, the external network resolves the internal MySQL host and both read-only mount sources match the existing web resource. The default container command remains idle; Coolify schedules the backup commands, so it does not duplicate Laravel Scheduler.
7. Open the **backup container** terminal. Initialize the repository only once, and only after confirming the dedicated bucket/prefix is new; for existing repositories use `restic snapshots` and the existing password instead. Run:

   ```sh
   restic init
   python3 /opt/pitmetric/backup.py backup
   python3 /opt/pitmetric/backup.py verify
   python3 /opt/pitmetric/backup.py retention-plan
   restic snapshots --host pitmetric-prod --tag pitmetric-complete
   ```

   Check for a complete snapshot, the presence of both media paths, and an off-server S3 upload. Do not accept an empty directory or a missing resource as a valid production backup. Local repositories are only enabled through an explicit test flag, which the Compose resource does not set.
8. Add a Coolify scheduled task on the **backup resource** targeting its `pitmetric-backup` container for `python3 /opt/pitmetric/backup.py backup`, initially daily (`15 2 * * *`). Set a weekly verification task (`30 3 * * 0`) running `python3 /opt/pitmetric/backup.py verify`. Times use the configured server timezone; adjust to operational quiet hours and never overlap with other heavy jobs. Confirm actual execution history, notifications and failures rather than relying on the existence of schedules. Coolify native database/volume backups can be kept as independent recovery copies; avoid simultaneously scheduling competing heavy operations.
9. After confirming a recovery drill, review `retention-plan`, explicitly set `PITMETRIC_BACKUP_ENABLE_RETENTION=1` and schedule `python3 /opt/pitmetric/backup.py retention-apply` weekly during a quiet period. The command performs a full data-integrity check before scoped expiration/pruning and always keeps the latest complete recovery point. It targets only complete snapshots for the configured stable host. Do not run with a different tag/host or a shared repository. Pending snapshots are excluded from this policy: investigate failed runs before manually deleting an identified incomplete snapshot. Monitor free space and repository growth.

### Recovery validation

CI creates a disposable MySQL database and test upload trees, generates an encrypted Restic snapshot, restores it into a separate directory, verifies the dump checksum, imports the dump into a distinct empty MySQL schema, checks data and media bytes, and tests wrong-key, missing-path, missing-database and scoped retention failures. CI uses a local encrypted repository with synthetic fixtures; it does not contact production or an actual S3 bucket. The production S3 connection, schedule and actual recovery drill must be verified by the operator.

For an actual drill, choose a complete snapshot by its explicit ID. Restore into a **new private directory** in the backup runner with adequate space (never the live mounts), e.g. `restic restore SNAPSHOT_ID --target /work/drill-UNIQUE --verify`. Locate the encrypted snapshot's restored `manifest.json` and the payload directory. Check `sha256sum -c database.sql.sha256` within the payload directory. Import the SQL into a new isolated MySQL instance/schema, restore the media into isolated staging mounts, and configure the separately escrowed original application key only for that isolated environment. Verify application login, archived posts, private files and team isolation. Do not overwrite any live database or media as part of a drill. Record actual restore time, data loss window and results before enabling retention.

The backup process does not activate itself on a Git push. Existing storage and the web process are unchanged. Deployment of the separate runner, credentials, schedule setup and initial successful off-server restore are operator actions.

References: [Restic repositories and S3](https://restic.readthedocs.io/en/stable/030_preparing_a_new_repo.html), [Restic backup](https://restic.readthedocs.io/en/stable/040_backup.html), [Restic retention](https://restic.readthedocs.io/en/stable/060_forget.html), [MySQL mysqldump](https://dev.mysql.com/doc/refman/8.4/en/mysqldump.html), [Coolify scheduled tasks](https://coolify.io/docs/core/automation/scheduled-tasks/overview).

## References

- [Coolify Laravel deployment guide](https://coolify.io/docs/applications/laravel)
- [Nixpacks PHP provider](https://nixpacks.com/docs/providers/php)
- [Nixpacks configuration file reference](https://nixpacks.com/docs/configuration/file)
