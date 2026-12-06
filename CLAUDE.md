# CLAUDE.md

## What This Repo Is

Lightcast, our in-house legacy PHP MVC framework (`nimasystems/lightcast` on Composer). It is in
maintenance mode: projects still run on it, so changes should be small, backwards-compatible bug and
security fixes. No new features unless asked.

## Branches and Versions (check which line you are on first)

| Line | Branch | Latest tag | Host project layout |
|------|--------|------------|---------------------|
| 1.5.x | `master` (this checkout) | `1.5.35` | `addons/plugins/snake_name/plugin.php`, `applications/` |
| 2.x | `origin/2.0` | `2.0.0` (on `security/audit-2026-11`, not on `2.0`) | PSR-4 `src/Plugins/PascalName`, `src/Applications/` |

Both lines are maintained. A host project's layout decides its line; projects don't move between them.

- The lines have diverged (2.0 renamed `source/assets/tasks` → `Tasks`, removed the project
  templates, rewrote config/plugin/database classes). A fix on one line is not on the other: port it
  by hand and tag each line separately.
- The 2.0 branch has its own, more detailed CLAUDE.md. It describes 2.x (PSR-4 host code,
  `app/local/lightcast` override, `strict_types`), and most of it does not apply here.
- Tag `1.5.31` (deb1339) is **not** on master: it points into the 2.0 line. Leave it, skip it, and pin
  exact versions.
- Releases are git tags, served to Composer by our Packistry registry (https://packagist.nimahosts.com/),
  not packagist.org. Consumers pin them in `composer.lock`. `CHANGELOG` has not been kept up on
  this line (last entry 1.5.1, 2013), and `LIGHTCAST_VER` in `source/libs/boot/bootstrap.php`
  still says `1.5.3`. Don't rely on either for the version.

## Verifying Changes

- `php tests/run.php` runs every regression check under `tests/` (`security/`, `regression/`): plain
  PHP scripts, no PHPUnit, exit code 1 on failure. Run them on **PHP 7.4 and 8.5** (CI does both):
  `docker run --rm -v "$PWD":/app -w /app devilbox/php-fpm:7.4-prod php tests/run.php` and, with any
  PHP 8.5 image that has mbstring, intl, yaml and pdo_sqlite,
  `docker run --rm -v "$PWD":/app -w /app <php-8.5-image> php -d error_reporting=-1 tests/run.php`. The Redis
  check is skipped unless `LC_TEST_REDIS` and `LC_TEST_PREDIS_AUTOLOAD` are set. Add a `*Test.php` file for
  every fix, and make sure it fails before the fix.
- The same code must run on **PHP 7.4 and 8.5** (`composer.json` requires `>=7.4`; hosts on both).
  The code has no `strict_types` and few typed properties; don't introduce PHP 8-only syntax. Lint
  with `php -l -d error_reporting=-1` on both versions: on 8.5 it must report no `Parse error|Fatal error`
  (deprecations are printed, they don't fail CI).
- The real check is a host project on the same line: point its `nimasystems/lightcast` at the branch
  or commit and exercise the affected path (web request, `./shell/cmd` task, Propel build).

## Layout and Gotchas

- `source/libs/` is the framework kernel: global `lc*` classes, no namespaces, one class per
  `*.class.php`. **A new class must be added to `source/assets/misc/autoload/autoload.php`**: production
  loads framework classes only from that committed map (it is rebuilt only with `DO_DEBUG`).
  `tests/regression/FrameworkClassMapTest.php` fails when one is missing. `source/3rdparty/` (Propel, Phing, PHPMailer, spyc, ...) and `source/packages/` are
  vendored copies: change them only to fix a bug, and say so in the commit.
- `shell/cmd` runs tasks against the framework's own app (`source/framework_app/`); task classes for
  it are in `source/assets/tasks/`. Projects have their own `shell/cmd`.
- Plugin locations: plugins are discovered before the YAML config is read, so `plugins.locations` in
  `project.yml` has no effect. Add locations by overriding `getAdditionalPluginLocations()` in the
  project configuration class.
- Templates: `{$var}` is HTML-escaped (ENT_QUOTES). Inside a JS string use `'{$var:js}'`; `:asis` is raw
  (DEV.md, "Output modifiers").
- Request log: `lcFileLoggerNG` writes a dump of each request (params, cookies, headers) before its first
  log line. `lcLogRedactor` builds it with secrets masked; `logger.redact_request_header: false` restores
  the raw dump, `logger.no_request_header: true` turns it off.
- Config: `env(NAME)` in YAML is resolved after parsing (`lcYamlFileParser::resolveEnvVars()`); an unset
  variable is null, not the literal `env(NAME)`.
- Client IP: `getRemoteAddr()` is the client behind trusted proxies only (`request.trusted_proxies`,
  default loopback only since 1.5.34, list a proxy on a private network; `false` trusts none, an empty YAML list is dropped by the configuration
  loader). Never read `X-Forwarded-For` or `Client-IP` directly.
- Sessions: `storage.cookie_secure|cookie_httponly|cookie_samesite|use_strict_mode` and
  `user.regenerate_session_id` (off by default; see DEV.md "Session security" before turning it on).
- `renderRaw()` defaults to `text/html`: pass the content type for anything that isn't HTML.
- `lcSys::correctShellParam()` adds backslashes *and* escapeshellarg()'s quotes. Don't use it in new code
  (use `escapeshellarg()`), and don't "fix" it: existing callers depend on its exact output.
- Still open: the bundled PHPMailer is 6.1.4 and the bundled Propel 1.7.2-dev blocks PHP 8.

## Coding Rules

### 1. Think Before Coding

**Don't assume. Don't hide confusion. Surface tradeoffs.**

Before implementing:

- State your assumptions explicitly. If uncertain, ask.
- If multiple interpretations exist, present them - don't pick silently.
- If a simpler approach exists, say so. Push back when warranted.
- If something is unclear, stop. Name what's confusing. Ask.

### 2. Simplicity First

**Minimum code that solves the problem. Nothing speculative.**

- No features beyond what was asked.
- No abstractions for single-use code.
- No "flexibility" or "configurability" that wasn't requested.
- No error handling for impossible scenarios.
- If you write 200 lines and it could be 50, rewrite it.

Ask yourself: "Would a senior engineer say this is overcomplicated?" If yes, simplify.

### 3. Surgical Changes

**Touch only what you must. Clean up only your own mess.**

When editing existing code:

- Don't "improve" adjacent code, comments, or formatting.
- Don't refactor things that aren't broken.
- Match existing style, even if you'd do it differently.
- If you notice unrelated dead code, mention it - don't delete it.

When your changes create orphans:

- Remove imports/variables/functions that YOUR changes made unused.
- Don't remove pre-existing dead code unless asked.

The test: Every changed line should trace directly to the user's request.

### 4. Goal-Driven Execution

**Define success criteria. Loop until verified.**

Transform tasks into verifiable goals:

- "Add validation" → "Write tests for invalid inputs, then make them pass"
- "Fix the bug" → "Write a test that reproduces it, then make it pass"
- "Refactor X" → "Ensure tests pass before and after"

For multi-step tasks, state a brief plan:

```
1. [Step] → verify: [check]
2. [Step] → verify: [check]
3. [Step] → verify: [check]
```

## For Developers

- See **DEV.md** for usage instructions and development workflows.
- See **INSTALL.md** for setup and installation instructions.

## For Users and Integrators

- See **README.md** for an overview and integration guidance.
