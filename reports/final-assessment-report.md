# Final Assessment Report

**Project:** Web Application Vulnerability Assessment & Remediation Lab
**Target:** DVWA (Damn Vulnerable Web Application) in an isolated VMware NAT lab
**Period:** December 2026
**Scoring:** CVSS 3.1

## 1. Summary

Five web application vulnerabilities were validated by hand, fixed in source code or server configuration, and retested. In all five cases the original attack no longer succeeded after the fix.

By demonstrated impact, two findings are **High** and three are **Medium**. The most serious are command injection and unrestricted file upload, both of which allowed code or commands to run on the server.

## 2. Scope

- **In scope:** SQL Injection, Stored Cross-Site Scripting, OS Command Injection, Cross-Site Request Forgery and Unrestricted File Upload, at the DVWA "Low" security level.
- **Also performed:** Nmap reconnaissance and two passive OWASP ZAP scans.
- **Out of scope:** other DVWA modules and security levels, active scanning, and any system outside the lab.

## 3. Results

| # | Finding | CVSS 3.1 | Severity | Demonstrated impact | Status after retest |
|---|---------|----------|----------|---------------------|---------------------|
| 1 | [SQL Injection](../vulnerabilities/01-sql-injection/README.md) | 4.3 (potential 8.1) | Medium (potential High) | All five user records returned by one query | Fixed |
| 2 | [Stored XSS](../vulnerabilities/02-stored-xss/README.md) | 5.4 | Medium | Stored script ran again on a fresh page load | Fixed |
| 3 | [OS Command Injection](../vulnerabilities/03-command-injection/README.md) | 8.8 | High | `id` ran as the web server account `www-data` | Fixed |
| 4 | [CSRF](../vulnerabilities/04-csrf/README.md) | 5.3 | Medium | Password change accepted with no token and no current password | Fixed |
| 5 | [Unrestricted File Upload](../vulnerabilities/05-file-upload/README.md) | 8.8 | High | Uploaded PHP marker file was executed by the server | Fixed |

"Fixed" applies to the tested Low-level code path only.

For CSRF, the cross-site proof of concept was blocked by the browser because the session cookie uses `SameSite=Strict`. The server-side weakness was shown with a same-site request. Cross-site exploitation was not demonstrated.

## 4. Key Risks

- **Server compromise:** command injection and file upload could give an attacker control of the web application and its data.
- **Data exposure:** SQL injection could expose more database content than was retrieved during testing.
- **Account takeover:** CSRF protection relied only on browser cookie behaviour, and stored XSS ran script in the application's own origin.

These are potential business impacts. Only the impact listed in section 3 was demonstrated.

## 5. Remediation Applied

| Finding | Control |
|---------|---------|
| SQL Injection | Prepared statement with a bound parameter |
| Stored XSS | HTML output encoding with `htmlspecialchars()` |
| Command Injection | IPv4 allow-list validation, then `escapeshellarg()` |
| CSRF | POST only, anti-CSRF token, current password check |
| File Upload | Extension allow-list, image content check, server-generated filename, PHP execution disabled in the upload directory |

## 6. Recommendations

1. Apply the same secure coding controls to every input and state-changing form, not only the tested ones.
2. Add anti-CSRF tokens to the command execution, upload and guestbook forms. Token absence was confirmed; exploitability was not tested.
3. Add `Content-Security-Policy`, anti-clickjacking and `X-Content-Type-Options` headers, set `SameSite` on the `security` cookie, and reduce server version disclosure.
4. Store uploaded files outside the web root.
5. Add logging for rejected input and rate limiting.
6. Run an authenticated active scan and verify its alerts by hand.

## 7. Limitations

- Testing covered a deliberately vulnerable training application, not a production system.
- Only the Low security level was patched.
- Both ZAP scans were passive. The first was unauthenticated; the authenticated one ran after remediation. Neither detects the five findings above with confidence, so manual testing is the basis for them.
- Command injection validation accepts IPv4 addresses only.
- The stored XSS fix covers the guestbook function only.

## 8. Further Detail

- [Lab architecture](../docs/architecture.md)
- [Methodology](../docs/methodology.md)
- [Vulnerability assessment report](../docs/vulnerability-assessment-report.md)
- [Remediation summary](../docs/remediation-summary.md)
