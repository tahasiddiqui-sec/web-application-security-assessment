# 02 - Stored Cross-Site Scripting (DVWA, Low security level)

| Item | Value |
|---|---|
| Affected component | Guestbook, `POST /DVWA/vulnerabilities/xss_s/`, fields `txtName` and `mtxMessage` |
| Vulnerable code (sink) | `dvwaGuestbook()` in `/var/www/html/DVWA/dvwa/includes/dvwaPage.inc.php` (original lines 610-629) |
| Weakness | CWE-79, Cross-site Scripting (stored) |
| OWASP Top 10 | A03:2021 Injection |
| Authentication needed | Yes, a logged-in DVWA session |
| Tested on | 19 Dec 2026, isolated VMware NAT lab |
| Final status | **Fixed and retested** (see section 6) |

## 1. Summary

The guestbook stores whatever a user types and later prints it into the page as raw HTML. A script submitted once is saved in the database and runs in the browser of every user who opens the page. In the lab, a harmless `alert()` fired on submission and again on a fresh page load, which proves the input persists and executes. The output is now HTML-encoded, so the same stored entry displays as plain text and does not run.

## 2. Discovery (Phase A)

The guestbook form sends:

`POST /DVWA/vulnerabilities/xss_s/` with body `txtName=probe&mtxMessage=hello-marker-123&btnSign=Sign+Guestbook`

Observations:
- There is no `user_token` on this form at the Low level (relevant to the CSRF finding).
- The browser limits the Name field to 10 characters and the Message field to 50. These limits are client-side only, so they are not a security control.

Evidence: [12-xss-baseline-request.png](../../evidence/vulnerability-testing/12-xss-baseline-request.png)

## 3. Assessment (Phase B)

Two pieces of code are involved.

**Input side**, `vulnerabilities/xss_s/source/low.php`: the code applies `trim`, `stripslashes` and `mysqli_real_escape_string`, then builds an `INSERT` by concatenation. `mysqli_real_escape_string` protects only the SQL context. It does nothing for HTML, so the input side is not where the XSS flaw lives.

Evidence: [14-xss-vulnerable-code.png](../../evidence/vulnerability-testing/14-xss-vulnerable-code.png)

**Output side (the real sink)**, `dvwaGuestbook()` in `dvwaPage.inc.php`: at every security level except `impossible`, the stored name and comment are placed into the HTML page unchanged.

Evidence: [15-xss-vulnerable-output-code.png](../../evidence/vulnerability-testing/15-xss-vulnerable-output-code.png)

**Root cause:** no HTML output encoding. Stored data is trusted when it is printed, so the browser treats attacker-supplied text as markup and script.

## 4. Controlled exploitation (Phase C)

Input used:
- Name: `xsstest`
- Message: `<script>alert('XSS-lab')</script>`

Result:
- The popup fired when the entry was submitted.
- The popup fired again on a fresh load of the guestbook page, with no new submission. This proves the payload is stored and runs for any user who opens the page.

Evidence: [13-xss-before-remediation.png](../../evidence/vulnerability-testing/13-xss-before-remediation.png)

**Demonstrated impact:** persistent JavaScript execution in the browser, in the application's origin. Only a harmless popup was used.

**Not demonstrated (potential impact only):** no cookies, tokens or other browser data were read or collected, and no actions were performed on behalf of a user. Anything beyond script execution is potential impact.

## 5. Remediation (Phase E)

`dvwaGuestbook()` was changed to encode both stored values for the HTML context on every security level:

```php
htmlspecialchars( $row[0], ENT_QUOTES, 'UTF-8' )   // name
htmlspecialchars( $row[1], ENT_QUOTES, 'UTF-8' )   // comment
```

Why this works:
- `htmlspecialchars` converts `<`, `>`, `&` and both quote characters into HTML entities, so the browser displays them as text and never parses them as markup.
- `ENT_QUOTES` also encodes single and double quotes, which matters if a value is ever placed inside an attribute.
- Encoding on output (not by stripping on input) is the context-appropriate control, because the correct encoding depends on where the data is printed.

`php -l` reports no syntax errors. The patched lines are now 618-619. Indentation in the file is mixed tabs and spaces, which is cosmetic.

Evidence: [16-xss-patched-code.png](../../evidence/remediation/16-xss-patched-code.png)

Diff: [02-stored-xss-dvwaPage.inc.php.diff](../../remediation/code-diffs/02-stored-xss-dvwaPage.inc.php.diff)

Only the diff is committed. The full `dvwaPage.inc.php` is a third-party file of about 24 KB, and the repository does not carry full copies of third-party files.

## 6. Retest (Phase F)

| Test | Result |
|---|---|
| Original stored payload (entry left in the database) | Displays as text, no popup |
| Fresh submission of the same payload | Displays as text, no popup |
| Page source | Contains `&lt;script&gt;alert(&#039;XSS-lab&#039;)&lt;/script&gt;` |
| Existing normal entries | Still render |

Evidence: [17-xss-retest.png](../../evidence/retesting/17-xss-retest.png), [18-xss-encoded-source.png](../../evidence/retesting/18-xss-encoded-source.png)

**Regression test:** Name `taha`, Message `a & b "quoted" <b>x</b>` displays literally, `x` is not bold, and no popup appears. Special characters are shown as typed and nothing is interpreted as markup.

Evidence: [19-xss-regression.png](../../evidence/retesting/19-xss-regression.png)

**Verification status: fixed.** The stored payload that previously executed no longer runs, and the root cause (missing output encoding) is addressed in code.

## 7. CVSS 3.1

| | Vector | Score | Severity |
|---|---|---|---|
| Stored XSS | `CVSS:3.1/AV:N/AC:L/PR:L/UI:R/S:C/C:L/I:L/A:N` | **5.4** | Medium |

| Metric | Value | Reason |
|---|---|---|
| Attack Vector | Network | Submitted and reached over HTTP |
| Attack Complexity | Low | One form field, no special conditions (screenshot 13) |
| Privileges Required | Low | Submitting needs a logged-in session |
| User Interaction | Required | A victim must open the guestbook page |
| Scope | Changed | The script runs in the victim's browser, outside the vulnerable server component. This follows the standard convention for XSS |
| Confidentiality | Low | **Potential.** Script in the application's origin could read page content. No data was read in testing |
| Integrity | Low | **Potential.** Script could alter the displayed page. Only a popup was shown |
| Availability | None | No effect demonstrated |

Demonstrated: persistent script execution. The Confidentiality and Integrity ratings follow the standard scoring convention for script execution in the application's origin, and the effects behind them are potential, not demonstrated. Scores were calculated with the CVSS 3.1 formulas and metric values from the FIRST specification.

## 8. Limitations

- The fix is in a shared include file and covers the guestbook function only. Other places that print user data were not reviewed.
- Stored data stays unsanitized in the database by design. The fix encodes on output.
- The input-side `INSERT` still uses `mysqli_real_escape_string` and concatenation. It was left as is and could become a prepared statement as defense in depth.
- No Content-Security-Policy was added or assessed. The passive ZAP scan after remediation reported a missing CSP header and a cookie without the HttpOnly flag. These are related hardening gaps that were not addressed.
- Only the Low security level was patched.
- The lab guestbook contains two extra `retest` entries from a double submit during testing.
