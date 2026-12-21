# Exception reporter failure safety — design

## Intent

The fatal error in the incident was not caused by application logic: Docker Desktop's
9p bind mount served `EIO` for `/var/www/html` project files, so Composer's classmap
could not include `BiometricLogRedactor` / `ErrorReportService`. Laravel's global
reporting callback at `bootstrap/app.php:153` then called the same unavailable class
while reporting the original exception, turning a handled exception into a fatal error.

Goals: error reporting must never mask the original failure; the fix must not depend on
any class or facade that reporting itself uses.

Non-goals: changing how reports are created, redacted, or rendered; changing the
`DirectoryNotFoundException` that triggered reporting.

## Approaches

1. **Outer dependency-free guard around the whole callback** (chosen). One outer
   `try/catch` wraps the existing body; its catch uses only plain PHP (`error_log()`),
   no facades and no app classes. Smallest change, and it covers failures in both the
   main path and the existing inner catch.
2. Replace `BiometricLogRedactor::redactText()` calls in the inner catch with plain-PHP
   truncation. Rejected: the inner catch also resolves `ExceptionTraceFormatter` and
   calls `Log::error()`, so this leaves other failure paths unguarded.
3. Extract reporting into a dedicated service. Rejected: the service itself would be
   un-loadable in the EIO scenario, so a bootstrap-level guard would still be needed.

## Design

- Wrap the entire body of the `$exceptions->report(...)` closure in an outer `try/catch`.
- Move the `config()` gate inside that guard.
- Outer catch emits a fixed message via `error_log()` — it includes only the failing
  class name, never exception messages or traces, so it cannot leak credentials.
- Existing inner `try/catch` stays unchanged; it now fails into the outer guard.
- The `render` callback resolves the same service; guard only that resolution and
  return `null` on failure so Laravel renders its default response. The earlier
  corrupt-payload `abort(400)` branch is deliberately left outside the guard.

## Tests

TDD seam: the HTTP path that triggers reporting/rendering. Given an unavailable
reporter dependency, a route that throws must still produce a normal 500 response
rather than an uncaught exception. Two red→green slices in
`tests/Feature/ErrorReporterFailureSafetyTest.php`: one for the reporting callback,
one for the render callback.
