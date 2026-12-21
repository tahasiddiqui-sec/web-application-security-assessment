# 01 - SQL Injection (DVWA, Low security level)

| Item | Value |
|---|---|
| Affected component | `GET /DVWA/vulnerabilities/sqli/`, parameter `id` |
| Vulnerable file | `/var/www/html/DVWA/vulnerabilities/sqli/source/low.php` (line 10 builds the query, line 11 executes it) |
| Weakness | CWE-89, SQL Injection |
| OWASP Top 10 | A03:2021 Injection |
| Authentication needed | Yes, a logged-in DVWA session |
| Tested on | 18 Dec 2026, isolated VMware NAT lab, PHP 8.4.29, MariaDB |
| Final status | **Fixed and retested** (see section 6) |

## 1. Summary

The `id` parameter is concatenated directly into a SQL query. An attacker can change the query logic and make the application return rows it was never meant to return. In the lab, a single quote made the application fail with an HTTP 500 error, and the classic `1' OR '1'='1` input returned all five users instead of one. The query was rewritten as a prepared statement and the original attack no longer works.

## 2. Discovery (Phase A)

The page takes a user ID and shows the matching first and last name. Burp Suite captured the request:

`GET /DVWA/vulnerabilities/sqli/?id=1&Submit=Submit`

`id=1` returns the `admin` record. `id` is the only user-controlled parameter. The session cookie value is redacted in the screenshot.

Evidence: [05-sqli-baseline-request.png](../../evidence/vulnerability-testing/05-sqli-baseline-request.png)

## 3. Assessment (Phase B)

Sending a single `'` as the `id` made the server return HTTP 500. The Apache error log shows a `mysqli_sql_exception` near `'''''` at line 1, raised at `low.php:11`. This tells us the input reaches the database as part of the SQL text.

Evidence: [06-sqli-error-log.png](../../evidence/vulnerability-testing/06-sqli-error-log.png)

The vulnerable code (line 10) builds the query with string concatenation. `$id` comes straight from `$_REQUEST['id']`:

```php
$query = "SELECT first_name, last_name FROM users WHERE user_id = '$id';";
```

There is no validation, no escaping and no parameterization.

Evidence: [07-sqli-vulnerable-code.png](../../evidence/vulnerability-testing/07-sqli-vulnerable-code.png)

**Root cause:** user input is mixed into the SQL statement itself, so the database cannot tell the developer's query from the attacker's input.

## 4. Controlled exploitation (Phase C)

Input used: `1' OR '1'='1`

Result: the page returned **all 5 users** instead of one. The `OR '1'='1'` condition is always true, so the `WHERE` filter no longer limits the result.

Evidence: [08-sqli-before-remediation.png](../../evidence/vulnerability-testing/08-sqli-before-remediation.png)

**Demonstrated impact:** a loss of confidentiality. The application returned every row of the result set, where the intended behaviour is one row per ID.

**Not demonstrated (potential impact only):** no other tables were read, no data was changed, and no database metadata was extracted. Testing deliberately stopped at the query-logic bypass, because that is enough to prove the root cause. Anything beyond that is treated as potential impact, and the database account's privileges were not assessed.

## 5. Remediation (Phase E)

The unsafe concatenation was replaced with a prepared statement, using `mysqli_prepare`, `mysqli_stmt_bind_param`, `mysqli_stmt_execute` and `mysqli_stmt_get_result`:

- The query text now contains a placeholder (`?`) instead of the user value.
- The `id` value is bound separately with type `s` (string).
- The database receives the SQL structure and the data as separate pieces, so the input can never become part of the SQL logic. This is why the fix addresses the cause, not just one payload.

`php -l` reports no syntax errors. The unused SQLite branch of the file was left untouched.

Evidence: [10-sqli-patched-code.png](../../evidence/remediation/10-sqli-patched-code.png)

Code: [vulnerable](../../remediation/vulnerable-code/sqli-low.php), [patched](../../remediation/patched-code/sqli-low.php), [diff](../../remediation/code-diffs/01-sqli-low.php.diff)

**Note on the diff:** the original file used CRLF line endings and the patched file uses LF, because the file was rewritten with a script. This is harmless to PHP and is not part of the security fix. The diff was generated with `diff -u --strip-trailing-cr`, so it shows only the real change (15 lines).

## 6. Retest (Phase F)

| Test | Input | Result |
|---|---|---|
| Original attack | `1' OR '1'='1` | Returns only `admin`, not all users |
| Single quote | `'` | No HTTP 500 |
| Variant | `abc' OR '1'='1` | Empty result |
| Regression | `1` | Still returns `admin` (normal function works) |
| Server log | after all tests | No new `mysqli_sql_exception` entries |

Evidence: [11-sqli-retest.png](../../evidence/retesting/11-sqli-retest.png), [09-sqli-clean-log.png](../../evidence/retesting/09-sqli-clean-log.png)

**Verification status: fixed.** The original proof of concept fails, and the code no longer builds queries from user input.

## 7. CVSS 3.1

Scored from the actual lab conditions for the original vulnerable state. A score is calculated for what was demonstrated and for what is potential, and the two are kept separate.

| | Vector | Score | Severity |
|---|---|---|---|
| **Demonstrated** | `CVSS:3.1/AV:N/AC:L/PR:L/UI:N/S:U/C:L/I:N/A:N` | **4.3** | Medium |
| Potential | `CVSS:3.1/AV:N/AC:L/PR:L/UI:N/S:U/C:H/I:H/A:N` | 8.1 | High |

| Metric | Value | Reason |
|---|---|---|
| Attack Vector | Network | Reached by an ordinary HTTP request to port 80 |
| Attack Complexity | Low | One input, no special conditions (screenshot 08) |
| Privileges Required | Low | The page needs a logged-in session |
| User Interaction | None | The attacker sends the request directly |
| Scope | Unchanged | Impact stays within the application and its database |
| Confidentiality | Low (demonstrated) / High (potential) | All rows of the result were returned, but only names were shown. Broader read access was not tested |
| Integrity | None (demonstrated) / High (potential) | No data was modified in testing |
| Availability | None | No effect was demonstrated |

Scores were calculated with the CVSS 3.1 formulas and metric values from the FIRST specification.

## 8. Limitations

- Exploitation stopped at the OR-based bypass by design. Data extraction and write access were not tested.
- Only the Low security level was patched. The Medium, High and Impossible levels were not changed.
- Input validation was not added. The prepared statement alone removes the injection, and validation could be added as defense in depth.
- The database account's privileges were not assessed, so the potential score is an estimate of what a flaw of this type allows.
