# Remediation Summary

This document lists every change made to fix the five vulnerabilities, why each change works, how it was verified, and what was left unfixed. Detailed findings are in [vulnerability-assessment-report.md](vulnerability-assessment-report.md).

## 1. Changes made

| # | Vulnerability | Root cause | Fix | Why it works | Files changed | Diff |
|---|---|---|---|---|---|---|
| 1 | [SQL Injection](../vulnerabilities/01-sql-injection/README.md) | User input concatenated into the SQL query | Prepared statement: `mysqli_prepare`, `mysqli_stmt_bind_param`, `mysqli_stmt_execute`, `mysqli_stmt_get_result` | The query structure and the value are sent to the database separately, so input can never become SQL | `vulnerabilities/sqli/source/low.php` | [01-sqli-low.php.diff](../remediation/code-diffs/01-sqli-low.php.diff) |
| 2 | [Stored XSS](../vulnerabilities/02-stored-xss/README.md) | Stored data printed into HTML without encoding | `htmlspecialchars( value, ENT_QUOTES, 'UTF-8' )` on both guestbook values at output | Special characters become HTML entities, so the browser shows them as text and never runs them | `dvwa/includes/dvwaPage.inc.php` (function `dvwaGuestbook()`) | [02-stored-xss-dvwaPage.inc.php.diff](../remediation/code-diffs/02-stored-xss-dvwaPage.inc.php.diff) |
| 3 | [Command Injection](../vulnerabilities/03-command-injection/README.md) | User input concatenated into a shell command | IPv4 allow-list check with `filter_var`, plus `escapeshellarg()` on the value | Anything that is not an IPv4 address is rejected before a command is built. Escaping is a second layer | `vulnerabilities/exec/source/low.php` | [03-cmdi-low.php.diff](../remediation/code-diffs/03-cmdi-low.php.diff) |
| 4 | [CSRF](../vulnerabilities/04-csrf/README.md) | State change authenticated by the session cookie alone, using GET | POST only, anti-CSRF token checked first, current-password check, token regenerated after each request | A forged request cannot know the token or the current password | `vulnerabilities/csrf/source/low.php`, `vulnerabilities/csrf/index.php` | [04-csrf-low.php.diff](../remediation/code-diffs/04-csrf-low.php.diff), [04-csrf-index.php.diff](../remediation/code-diffs/04-csrf-index.php.diff) |
| 5 | [File Upload](../vulnerabilities/05-file-upload/README.md) | Any file accepted, client-chosen name, stored where Apache runs PHP | Layer 1: PHP execution disabled in the upload folder and PHP-type files denied. Layer 2: extension allow-list, image content check with `getimagesize()`, server-generated filename | Even if a script were stored, the server will not run it. The application also refuses non-images in the first place | `vulnerabilities/upload/source/low.php`, Apache `000-default.conf` | [05-upload-low.php.diff](../remediation/code-diffs/05-upload-low.php.diff), [05-apache-000-default.conf.diff](../remediation/code-diffs/05-apache-000-default.conf.diff) |

All paths are under `/var/www/html/DVWA/` on the target, except the Apache configuration, which is `/etc/apache2/sites-enabled/000-default.conf`.

## 2. How each fix was checked

For every fix, the original proof of concept was repeated and a normal use case was tested to confirm the feature still works. Each patched PHP file was checked with `php -l`.

| # | Original attack now | Normal use afterwards | Retest evidence |
|---|---|---|---|
| 1 | `1' OR '1'='1` returns only `admin`. A single quote no longer causes an error. No new database exceptions in the Apache log | `id=1` still returns `admin` | [11-sqli-retest.png](../evidence/retesting/11-sqli-retest.png), [09-sqli-clean-log.png](../evidence/retesting/09-sqli-clean-log.png) |
| 2 | The old stored payload and a fresh one display as text with no popup. The page source shows the entities | Ordinary entries and special characters display correctly | [17-xss-retest.png](../evidence/retesting/17-xss-retest.png), [18-xss-encoded-source.png](../evidence/retesting/18-xss-encoded-source.png), [19-xss-regression.png](../evidence/retesting/19-xss-regression.png) |
| 3 | `127.0.0.1; id` returns the Invalid input message with no `uid=`. `127.0.0.1 && whoami` is also rejected | `127.0.0.1` still gives normal ping output | [24-cmdi-retest.png](../evidence/retesting/24-cmdi-retest.png), [25-cmdi-regression.png](../evidence/retesting/25-cmdi-regression.png) |
| 4 | The original request, resent through Repeater with a valid cookie, no longer changes the password | A legitimate password change through the form works, twice | [31-csrf-retest.png](../evidence/retesting/31-csrf-retest.png), [32-csrf-regression.png](../evidence/retesting/32-csrf-regression.png) |
| 5 | The earlier PHP file returns 403 Forbidden. A new PHP upload is rejected | A real image uploads and is saved under a random name | [37-upload-config-fix-retest.png](../evidence/remediation/37-upload-config-fix-retest.png), [39-upload-retest-rejected.png](../evidence/retesting/39-upload-retest-rejected.png), [40-upload-regression.png](../evidence/retesting/40-upload-regression.png) |

## 3. Side effects and record-keeping notes

- **Line endings.** The original SQL injection and command injection files used CRLF line endings, and the patched versions use LF because they were rewritten with a script. This is harmless to PHP and is not part of the security fix. Diffs were generated with line-ending differences ignored, so they show only the real change.
- **Apache original not saved.** The Apache site configuration was edited without a backup, and a first edit attempt caused a syntax error that was fixed by rewriting the file. The "vulnerable" copy in the repository is a reconstruction (the live file minus the added block). The diff accurately shows the added block.
- **Shared include file.** The XSS fix is in a file shared by DVWA, so only the diff is stored in the repository.
- **Extra change in the CSRF fix.** The current-password check goes beyond DVWA's own High level, on purpose, so that a leaked token alone is not enough.

## 4. What was not fixed

| Item | Why it matters | Suggested next step |
|---|---|---|
| Only the Low security level was patched | DVWA switches code by security level, so other levels still run the old code | Patch every level, or remove the level switch in a real application |
| Uploads are stored inside the web root | Execution is blocked, but a configuration mistake could re-expose the folder | Store uploads outside the web root, add a server-side size limit, and serve them through a script |
| No anti-CSRF token on the guestbook, ping and upload forms | The absence of a token is confirmed. Exploitability was not tested | Protect every state-changing form with the same token check |
| No Content-Security-Policy, anti-clickjacking or `X-Content-Type-Options` header | Confirmed missing on `login.php`. A CSP would limit the damage of any future XSS | Add the headers in the Apache configuration |
| `Server` header shows the Apache version | Confirmed on `login.php`. It helps an attacker choose exploits | Reduce the Apache version disclosure in the server configuration |
| `security` cookie has no `SameSite` attribute | Confirmed on `login.php` | Set the attribute on all cookies |
| Guestbook `INSERT` still uses string escaping | Escaping protects the SQL context, but a prepared statement is stronger | Convert to a prepared statement |
| Command-injection fix accepts IPv4 only | Hostnames and IPv6 are rejected | Extend validation only if needed, keeping the allow-list approach |
| Plain HTTP, no rate limiting, no logging of rejected input | Reduces detection and protection in a real deployment | HTTPS, rate limiting and security logging |

## 5. Priority if this were a production application

1. **Command injection (8.8) and file upload (8.8)** first. Both allow code to run on the server.
2. **SQL injection.** The demonstrated score is 4.3, but the potential score is 8.1. Until the database account's privileges are reviewed, treat it as High.
3. **CSRF (5.3) and stored XSS (5.4)** next, plus the missing anti-CSRF tokens on other forms.
4. **Header and cookie hardening** last. These are quick changes that reduce the impact of future flaws.
