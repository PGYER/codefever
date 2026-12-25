# Docker 镜像安装

## Upgrading sessions and email verification

Back up the database and configuration. Rebuild or deploy an image containing
the fixes. The updated entrypoint applies `misc/db_email_codes.sql` and replaces
template secrets on first start. For a manual upgrade, apply that SQL file to
the application database and run `php misc/initialize_secrets.php` from the
repository root before restarting services.

Existing custom values are preserved. Rotate any previously shared or exposed
`session.key` and `gateway.token` in `env.yaml` using separate outputs from
`openssl rand -hex 32`. Missing, identical or shorter-than-32-character secrets
prevent startup. Preserve the configuration securely when recreating containers.
Use the same secrets and database across replicas. Restart PHP, gateways and
workers together. Users must log in again and request fresh verification codes.

Email verification no longer uses `totp.salt`. Check the local PHP `mail()`
transport. Behind a proxy, configure trusted forwarding of the client IP to
`REMOTE_ADDR` so users do not share the same rate limit.