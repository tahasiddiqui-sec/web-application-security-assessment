# 04 - Cross-Site Request Forgery (DVWA, Low security level)

| Item | Value |
|---|---|
| Affected component | Change-password function, `GET /DVWA/vulnerabilities/csrf/` |
| Vulnerable files | `vulnerabilities/csrf/source/low.php` (request handling) and `vulnerabilities/csrf/index.php` (form) |
| Weakness | CWE-352, Cross-Site Request Forgery |
| OWASP Top 10 | A01:2021 Broken Access Control (CWE-352 is listed under this category) |
| Authentication needed | The victim must be logged in. The attacker needs no account |
| Tested on | 19 Dec 2026, isolated VMware NAT lab |
| Final status | **Fixed and retested** (see section 6). Cross-site exploitation was **not** demonstrated (see section 4) |

## 1. Summary

The change-password function accepts the new password in the URL and checks only the session cookie. It has no anti-CSRF token and does not ask for the current password. Any request that carries a valid session cookie therefore changes the password. In the lab, the server-side flaw was proven with a same-site request. A cross-site attack page was blocked by the browser because the session cookie is issued with `SameSite=Strict`, so the browser sent no cookie. The function now accepts POST only, requires a per-session token, and requires the current password.

## 2. Discovery (Phase A)

The form is `GET /DVWA/vulnerabilities/csrf/?password_new=...&password_conf=...&Change=Change`, with `action="#"` and `method="GET"`. It has no `user_token` and no current-password field at the Low level. Burp request #20 confirmed that a change request carries only the new password values and the session cookie.

Evidence: [27-csrf-baseline-request.png](../../evidence/vulnerability-testing/27-csrf-baseline-request.png)

## 3. Assessment (Phase B)

`low.php` reads `$_GET['password_new']` and `$_GET['password_conf']` and updates `users.password` for the current user (`dvwaCurrentUser()`). It performs no token check, no Referer check and no current-password check. The only authentication is the session cookie.

Evidence: [28-csrf-vulnerable-code.png](../../evidence/vulnerability-testing/28-csrf-vulnerable-code.png)

The form is built in a separate file, `index.php`. It hardcodes `method="GET"` for every security level and adds a token field only for the `high` and `impossible` levels.

**Root cause:** the server cannot tell whether the request was made on purpose by the user or sent by another site that rides on the browser's cookie. State is changed on cookie authentication alone.

## 4. Controlled exploitation (Phase C)

**What was proven (server-side flaw).** During discovery, a password change was submitted through the real form (Burp #20). It changed the password with no token and no current password, because that request carried a valid session cookie. This is a legitimate same-site request, not an attack, and the password was reset afterward. It proves that the server accepts a state-changing request authenticated only by the cookie.

**Cross-site attempt (blocked by the browser).** A local proof-of-concept page used an `<img>` tag pointing at the password-change URL. It was served from a different origin and loaded in the logged-in Firefox. The browser sent the request **without any Cookie header**, because the application's `PHPSESSID` cookie is issued with `SameSite=Strict`. The server treated the request as anonymous and redirected to `login.php` (Burp #21). The real admin session was unaffected. DVWA's own CSRF help page documents this SameSite behavior.

Evidence: [29-csrf-before-remediation.png](../../evidence/vulnerability-testing/29-csrf-before-remediation.png). The session ID is redacted in this screenshot.

**Demonstrated impact:** the server accepts a cookie-only password change with no token and no current password.

**Not demonstrated (potential impact only):** a successful cross-site password change. In this lab the browser's `SameSite=Strict` cookie setting stopped the attack before it reached the application's logic. Impact beyond the password change, such as account takeover, is potential.

## 5. Remediation (Phase E)

**`source/low.php`** was rewritten (original preserved as a backup):
- It processes the request only when `$_SERVER['REQUEST_METHOD'] === 'POST'` and all required POST fields are present.
- It calls `checkToken()` with the submitted `user_token` and the session token **before doing anything else**.
- **Current-password check:** it fetches the stored hash for the current user and rejects the change if the submitted current password does not match. This goes beyond DVWA's own High level and closes the case where a token alone is bypassed.
- It calls `generateSessionToken()` at the end, so a new token is issued for the next request. This pattern was adapted from DVWA's own `high.php` after reading its source.

**`index.php`** was changed with four exact replacements (each anchor matched once before writing):
- The form uses `POST` for the Low level only, through a new `$csrfFormMethod` variable. The other levels still use GET.
- The current-password field is rendered for the Low level.
- `tokenField()` is added for the Low level.

Why this works:
- **The token:** a cross-site page cannot read the token that the server put into the victim's session, so it cannot build a valid request. Validating it server-side, before any other action, is the control that stops CSRF.
- **POST only:** state changes no longer ride in the URL, where they end up in logs and history. This is hygiene. It is not the protection by itself, because a POST can also be forged. The token is what blocks the attack.
- **Current password:** a forged request would also need a secret the attacker does not have.

`php -l` reports no syntax errors on either file.

Evidence: [30-csrf-patched-code.png](../../evidence/remediation/30-csrf-patched-code.png) (`low.php`), [33-csrf-code-diff.png](../../evidence/remediation/33-csrf-code-diff.png) (`index.php` diff)

Code: [vulnerable low.php](../../remediation/vulnerable-code/csrf-low.php), [patched low.php](../../remediation/patched-code/csrf-low.php), [vulnerable index.php](../../remediation/vulnerable-code/csrf-index.php), [patched index.php](../../remediation/patched-code/csrf-index.php)

Diffs: [04-csrf-low.php.diff](../../remediation/code-diffs/04-csrf-low.php.diff) (57 lines), [04-csrf-index.php.diff](../../remediation/code-diffs/04-csrf-index.php.diff) (32 lines)

## 6. Retest (Phase F)

The browser's SameSite behavior blocked the original attack, so repeating the browser test would not show whether the server is safe. The retest isolates the server code instead: the original attack request (Burp #21) was resent through Burp **Repeater** with a valid session cookie attached by hand. The response showed the normal unchanged form and **no** "Password Changed" message. The patched application itself now rejects the original request (GET, no token), independent of the browser.

Evidence: [31-csrf-retest.png](../../evidence/retesting/31-csrf-retest.png). The session ID is redacted.

**Regression test:** a legitimate change through the real form, run twice (`password` to `regtest1` and back to `password`). Both showed "Password Changed." The token and current-password flow works for genuine use.

Evidence: [32-csrf-regression.png](../../evidence/retesting/32-csrf-regression.png)

**Verification status: fixed.** The original request is rejected by the server, and the code now requires POST, a valid token and the current password.

## 7. CVSS 3.1

| | Vector | Score | Severity |
|---|---|---|---|
| CSRF | `CVSS:3.1/AV:N/AC:H/PR:N/UI:R/S:U/C:N/I:H/A:N` | **5.3** | Medium |

| Metric | Value | Reason |
|---|---|---|
| Attack Vector | Network | The attack page is delivered over the network |
| Attack Complexity | High | The cross-site attack was blocked in testing by `SameSite=Strict`, so it depends on conditions outside the attacker's control (screenshot 29) |
| Privileges Required | None | The attacker needs no account on the application |
| User Interaction | Required | A logged-in victim must load the attacker's page |
| Scope | Unchanged | The impact stays within the application |
| Confidentiality | None | The password change itself reads no data |
| Integrity | High | An attacker-chosen password replaces the victim's password. This is an account-level change |
| Availability | None | No effect demonstrated |

If the browser did not block the cross-site request, Attack Complexity would be Low and the score would be 6.5. The report uses 5.3 because that is what the lab conditions showed. Account takeover after the password change is potential impact and is not scored. Scores were calculated with the CVSS 3.1 formulas and metric values from the FIRST specification.

## 8. Limitations

- Cross-site exploitation was not demonstrated. The server-side flaw was proven with a same-site request.
- The retest was run through Repeater with a manually attached cookie. Negative tests with an invalid token or a wrong current password were not recorded.
- The token comes from DVWA's own helper functions, and their randomness was not independently reviewed.
- The stored password comparison uses MD5, as the application already does. Changing the hashing was out of scope.
- Only the Low level was patched. The Medium level still uses GET.
- The same missing-token pattern was observed on the Command Injection and Stored XSS forms at the Low level, and the passive ZAP scan flagged missing anti-CSRF tokens on three pages. Those forms were not assessed for CSRF or fixed in this project.
