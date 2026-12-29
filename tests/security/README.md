# Standalone security regression tests

Run from the repository root with Git and PHP 7.4+ including cURL, DOM, GD, OpenSSL and PDO SQLite.

```sh
php tests/security/revision_command_test.php
php tests/security/repository_read_permission_test.php
php tests/security/repository_comparison_permission_test.php
php tests/security/tag_command_test.php
php tests/security/tag_list_command_test.php
php tests/security/doc_path_test.php
php tests/security/webhook_permission_test.php
php tests/security/member_role_permission_test.php
php tests/security/api_csrf_test.php
php tests/security/user_output_encoding_test.php
php tests/security/webhook_target_test.php
php tests/security/authorized_key_entry_test.php
php tests/security/cross_repository_command_test.php
php tests/security/merge_git_arguments_test.php
php tests/security/object_scope_permission_test.php
php tests/security/email_code_test.php
php tests/security/password_reset_mail_test.php
php tests/security/session_secret_test.php
php tests/security/avatar_test.php
php tests/security/gateway_account_test.php
php tests/security/login_mfa_test.php
php tests/security/log_privacy_test.php
```

These tests use temporary fixtures and do not need a database server, application
configuration, credentials, or a running CodeFever instance. Each script exits
with a nonzero status on failure and removes its own fixtures.

`revision_command_test.php` executes the Git command builders through the same
shell batch utility used by the repository model. It covers commit details,
containing refs, ordinary and initial-commit diffs, tag deletion, shell
metacharacters, Git option injection, and legitimate revision syntax.

`tag_list_command_test.php` pushes ordinary, annotated, and shell-punctuation
tags to a disposable bare repository, then invokes the original
`Repository_model::getTags()` path, including its Git builders and shell runner.
It verifies literal names, commit details, annotations, and absence of injected
marker files, and checks rejection of option-like tag arguments. Only model
construction and database-backed repository/user lookups are replaced with
fixtures; this is not an HTTP/SSH gateway integration test.

`repository_read_permission_test.php` invokes the real commit-detail,
containing-ref, and last-commit controller methods with request, service, and model doubles. It
checks the requested repository/user/read permission and verifies that denied
requests cannot reach the model. It does not replace HTTP or database-backed
integration testing.

`repository_comparison_permission_test.php` covers local/cross-repository diffs
and commit comparisons, with and without merge-request parameters and version
comparison. It checks source and target read access before model calls, and
verifies that a fixture content marker is returned only to authorized readers.
It also exercises the real merge-request object resolver to reject mismatched
repository identities and checks the existing joined-repository scope of the
related merge-request listing. Request/service/storage dependencies are doubles;
these checks do not require a running database or HTTP deployment.

## Documentation path regression checks

Run with PHP 7.4 or a compatible newer version:

```sh
php tests/security/doc_path_test.php
```

The standalone test uses the real documentation controller and URI parser with
disposable filesystem fixtures. It requires neither Composer dependencies nor a
database. Controller construction and view rendering are stubbed; this is not a
full deployment test.

Coverage includes normal Chinese/English Markdown and menus, the sequential URI
replacement bypass, deeper traversal, sibling directory prefix collisions,
external file/directory symlinks, image paths, non-Markdown files, missing files,
empty directories and NUL bytes. Fixtures contain only test markers and are
removed on shutdown.

For a deployment smoke test, also verify that `/doc/cn/` and `/doc/en/` redirect
to their welcome documents, that a normal documentation image still loads, and
that a request targeting a disposable file outside the documentation root
returns 404 without its contents. Never use real secrets as test fixtures.

## Webhook authorization checks

`webhook_permission_test.php` invokes the real controller and model methods with
synthetic database rows and permission inputs. It checks cross-repository and
revoked-member denial for webhook reads, edits, deletes and both log endpoints,
repository-scoped update/delete queries, missing objects, and authorized controls.
Run with PHP 7.4 or newer. These checks do not require a live HTTP server or database.

## Member role authorization checks

`member_role_permission_test.php` exercises the real repository/group role APIs,
permission service and member persistence with synthetic rows. It covers
Maintainer self-promotion followed by deletion, grants above the caller role,
changes to higher-role members, inherited group roles, and authorized role and
Owner-only deletion controls. Run with PHP 7.4 or newer. No live database or
HTTP server is required.

## Advisory GHSA-r658-j569-gw7f

`api_csrf_test.php` exercises the real session API authenticator against forged
form, multipart and JSON requests, valid browser headers, safe methods and
gateway-token authentication. Unsafe session API requests now require the
existing `codefever-end-env: codefever-app` header; custom clients using session
cookies must send it as well. Cross-origin access must not be enabled for
untrusted origins at a reverse proxy. The framework's global CSRF switch is
unchanged because enabling it alone would break existing multipart API clients.

`user_output_encoding_test.php` renders the real login and password-reset
templates with inert injection markers and verifies HTML attributes and script
string encoding. Includes and translations are fixtures; this is not a browser
execution test.

`webhook_target_test.php` covers private/reserved IPv4 and IPv6, alternative IP
syntax, credentials, unsupported protocols, mixed DNS responses, DNS changes,
address pinning, proxy bypass and redirect prevention. It exercises the real
dispatcher with deterministic DNS and Guzzle transport doubles, never sending
requests to real internal services. Requires the PHP cURL extension. Production
delivery explicitly uses Guzzle's cURL handler and fails closed without cURL.
Webhook URLs accept HTTP/HTTPS public destinations; private targets and automatic
redirects are no longer supported. URL syntax and literal addresses are checked
on save; hostname addresses are checked and pinned immediately before delivery,
including for previously saved webhooks. Public endpoint response diagnostics
remain available to webhook editors.

Webhook configuration and logs now require `UAC_REPO_WEBHOOK_EDIT`, rather than
read access. Secrets are redacted by default in model normalization and are
included only by the two editor-authorized configuration endpoints, preserving
the existing editing workflow. `webhook_permission_test.php` covers the role
boundary as well as cross-repository access. `member_role_permission_test.php`
also verifies that Maintainers cannot remove Owners in repositories or groups;
existing same-role management and creator protection remain intact.

The standalone tests use request, storage, DNS or transport doubles where noted.
They do not replace a deployed HTTP/browser test or a live Guzzle/cURL transport
integration check. Before rollout, verify normal browser account/repository
operations and delivery to a controlled public webhook endpoint. Use disposable
fixtures when checking blocked requests; never probe production metadata or
private services for validation.

## Cross-repository command injection (GHSA-q9r4-62vq-hxm3)

Run `php tests/security/cross_repository_command_test.php` with PHP 7.4+ and Git.
The test executes the real remote diff/log model entry points, shell batching
and Git against disposable local bare repositories. It checks both revision
arguments for shell syntax, control characters, Git options and range injection,
asserts that rejected requests create neither marker files nor temporary remotes,
and verifies successful comparisons and remote cleanup. Storage/user lookups
and the remote access URL use fixtures; no HTTP server or database is required.

Remote comparisons preserve ordinary refs and revision suffixes, including HEAD,
but reject whitespace, shell metacharacters, option-like input and nested ranges.
The execution layer also validates packed arguments and shell-quotes the range,
remote URL, remote name and log format.

## Git shell arguments and SSH authorized keys

`revision_command_test.php` also covers the last commit log, object reads,
branch and commit lists, revision comparisons, and branch mutations. It checks
shell output redirection, Git option injection, and literal paths with spaces,
leading hyphens, and shell punctuation.

Run `php tests/security/authorized_key_entry_test.php` to exercise the SSH
worker's real append function against a temporary file. The test checks that
legacy labels cannot add a second entry, malformed fields leave the file
unchanged, and legitimate keys keep the forced command and SSH restrictions.

On upgrade, restart the SSH key worker so it loads the patched code. The fix
prevents new injected entries. Review existing authorized keys for entries
created before the upgrade and remove unauthorized entries.

## Merge arguments and object ownership

Run `php tests/security/merge_git_arguments_test.php` with Git installed.
It checks that invalid branch names and commit IDs are rejected before Git
runs, then uses local repositories to verify fast-forward, merge-commit and
squash flows. The test uses no network credentials or live repository.

Run `php tests/security/object_scope_permission_test.php` to verify permission
checks for merge-request creation, fork-source lookups, protected branch rules,
and commit emails. API/model methods run with synthetic account and repository
records. The member role test also verifies duplicate invitations preserve
direct and inherited roles and removed members can still be invited again.

## Email, sessions and permissions

The email code tests run the conditional updates and one-time deletes in
memory using SQLite. The adapter translates MySQL's insert-ignore syntax and
removes the cleanup batch limit. The password reset test drives both steps of
the controller with a mock mail transport and a temporary PHP session. The
service PHPUnit test uses the configured test database with the
`misc/db_email_codes.sql` migration applied.

The session test checks installation-specific secrets, restart stability,
authenticated cookie round-trips, rejection of tampering and key rotation.
The object scope test also checks group activity reads, enabling and disabling
notifications, and previously stored preferences after membership changes.
