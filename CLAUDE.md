# CLAUDE.md

## What This Repo Is

Lightcast, our in-house legacy PHP MVC framework (`nimasystems/lightcast` on Composer). It is in
maintenance mode: projects still run on it, so changes should be small, backwards-compatible bug and
security fixes. No new features unless asked.

## Branches and Versions (check which line you are on first)

| Line | Branch | Latest tag | Host project layout |
|------|--------|------------|---------------------|
| 1.5.x | `master` (this checkout) | `1.5.32` (40efa92) | `addons/plugins/snake_name/plugin.php`, `applications/` |
| 2.x | `origin/2.0` | `2.0.0` (on `security/audit-2026-11`, not on `2.0`) | PSR-4 `src/Plugins/PascalName`, `src/Applications/` |

Both lines are maintained. A host project's layout decides its line; projects don't move between them.

- The lines have diverged (2.0 renamed `source/assets/tasks` → `Tasks`, removed the project
  templates, rewrote config/plugin/database classes). A fix on one line is not on the other: port it
  by hand and tag each line separately.
- `origin/2.0` lags the `2.0.0` tag by the five security commits; it has not been fast-forwarded.
- The 2.0 branch has its own, more detailed CLAUDE.md. It describes 2.x (PSR-4 host code,
  `app/local/lightcast` override, `strict_types`), and most of it does not apply here.
- Tag `1.5.31` (deb1339) is **not** on master: it points into the 2.0 line. Leave it, skip it, and pin
  exact versions. The next 1.5 release is `1.5.33`.
- Releases are git tags, served to Composer by our Packistry registry (https://packagist.nimahosts.com/),
  not packagist.org. Consumers pin them in `composer.lock`. `CHANGELOG` has not been kept up on
  this line (last entry 1.5.1, 2013), and `LIGHTCAST_VER` in `source/libs/boot/bootstrap.php`
  still says `1.5.3`. Don't rely on either for the version.

## Verifying Changes

- There is no test suite on this line (2.x has `tests/security/`, plain PHP, run with
  `php tests/security/run.php`).
- Target **PHP 7.4** syntax (production hosts run 7.4; `composer.json` allows `>=7.1`). The code has
  no `strict_types`, typed properties, arrow functions or `void` returns; don't introduce PHP 8 syntax.
  The local `php` is 8.x, so `php -l` doesn't catch 8.x-only syntax and floods you with deprecations.
- The real check is a host project on the same line: point its `nimasystems/lightcast` at the branch
  or commit and exercise the affected path (web request, `./shell/cmd` task, Propel build).

## Layout and Gotchas

- `source/libs/` is the framework kernel: global `lc*` classes, no namespaces, one class per
  `*.class.php`. `source/3rdparty/` (Propel, Phing, PHPMailer, spyc, ...) and `source/packages/` are
  vendored copies: change them only to fix a bug, and say so in the commit.
- `shell/cmd` runs tasks against the framework's own app (`source/framework_app/`); task classes for
  it are in `source/assets/tasks/`. Projects have their own `shell/cmd`.
- Request log: `lcFileLoggerNG::onRequestStart()` writes each request's GET/POST/PUT/DELETE params,
  cookies and headers to the log, including passwords and session cookies.
  `logger.no_request_header: true` turns it off. This has put plaintext passwords into production
  logs. Lightcast has no redaction yet (true on 2.x as well).
- Known security gaps on 1.5.x (fixed only in 2.0.0, by the 2026-11 security audit work):
  - `{$var}` in templates uses bare `htmlspecialchars()` (`lcHTMLTemplateViewFilter`), so single
    quotes are not escaped. There is no `:js` modifier.
  - `lcWebResponse` adds `; charset=` only to `text/*` content types.
  - `lcRedis::set()` without a `lifetime` calls `SETEX` with a null TTL, which Redis rejects. With
    no server configured you get an undefined-index notice instead of an error.
  - The bundled PHPMailer is 6.1.4 (2.0.0 still bundles the same version).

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
