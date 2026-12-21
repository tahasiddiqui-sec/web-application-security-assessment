# 03 - OS Command Injection (DVWA, Low security level)

| Item | Value |
|---|---|
| Affected component | Ping tool, `POST /DVWA/vulnerabilities/exec/`, parameter `ip` |
| Vulnerable file | `/var/www/html/DVWA/vulnerabilities/exec/source/low.php` (line 5 reads the input, line 14 runs the command) |
| Weakness | CWE-78, OS Command Injection |
| OWASP Top 10 | A03:2021 Injection |
| Authentication needed | Yes, a logged-in DVWA session |
| Tested on | 19 Dec 2026, isolated VMware NAT lab |
| Final status | **Fixed and retested** (see section 6) |

## 1. Summary

The ping page builds an operating-system command by joining the user's input onto a command string. Shell characters such as `;`, `&&` and `|` end the ping command and start a second one. In the lab, adding `; id` to a valid address returned the ping output followed by the identity of the web server account. The input is now validated as an IPv4 address before any command runs, and the value is also shell-escaped.

## 2. Discovery (Phase A)

A normal input of `127.0.0.1` returns four ping replies. Burp Suite captured the request:

`POST /DVWA/vulnerabilities/exec/` with body `ip=127.0.0.1&Submit=Submit`

`ip` is the only user-controlled parameter. There is no `user_token` on this form at the Low level (relevant to the CSRF finding).

Evidence: [20-cmdi-baseline-request.png](../../evidence/vulnerability-testing/20-cmdi-baseline-request.png)

## 3. Assessment (Phase B)

The vulnerable file is 21 lines. Two lines matter:

```php
$target = $_REQUEST[ 'ip' ];                          // line 5, no validation
$cmd = shell_exec( 'ping  -c 4 ' . $target );         // line 14
```

The Windows branch (line 10) follows the same pattern. The input goes straight from the request into the command string.

Evidence: [21-cmdi-vulnerable-code.png](../../evidence/vulnerability-testing/21-cmdi-vulnerable-code.png)

**Root cause:** user input is concatenated into a shell command, so the shell cannot tell the intended arguments from extra commands. Shell metacharacters (`;`, `&&`, `|`) begin additional commands.

## 4. Controlled exploitation (Phase C)

Input used: `127.0.0.1; id`

Result: the response contained the normal ping output, followed by:

`uid=33(www-data) gid=33(www-data) groups=33(www-data)`

In Burp the request was #32 with body `ip=127.0.0.1%3B+id&Submit=Submit`, and the response contained `uid=`.

Evidence: [22-cmdi-before-remediation.png](../../evidence/vulnerability-testing/22-cmdi-before-remediation.png)

**Demonstrated impact:** an arbitrary operating-system command ran on the server as the web server account `www-data`. Only the harmless `id` command was run.

**Not demonstrated (potential impact only):** no files were read or changed, no data was collected, and no other commands were run. What an attacker could do beyond that depends on the permissions of `www-data` and is potential impact.

## 5. Remediation (Phase E)

A backup of the original file was taken first. The patched file is 25 lines and does three things:

1. `trim( $_REQUEST['ip'] )` cleans the input.
2. An allow-list check, `filter_var( $target, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 )`. If the value is not a valid IPv4 address, the page returns `Invalid input: please enter a valid IPv4 address.` and runs no command at all.
3. When a command is run, the value is wrapped in `escapeshellarg( $target )`. The Windows branch does the same.

Why this works:
- Shell execution cannot be removed completely, because PHP has no built-in ping. So the fix limits what can reach the shell.
- **Validation comes first.** A string that is not an IPv4 address never reaches the shell, so `;`, `&&` and `|` are rejected before any command is built. An allow-list of known-good input is stronger than trying to block bad characters.
- **`escapeshellarg` is defense in depth.** If a value ever passed validation, it would still be passed to the shell as a single quoted argument.

`php -l` reports no syntax errors. The line endings changed from CRLF to LF because the file was rewritten with a script, which is cosmetic.

Evidence: [23-cmdi-patched-code.png](../../evidence/remediation/23-cmdi-patched-code.png), [26-cmdi-code-diff.png](../../evidence/remediation/26-cmdi-code-diff.png)

Code: [vulnerable](../../remediation/vulnerable-code/cmdi-low.php), [patched](../../remediation/patched-code/cmdi-low.php), [diff](../../remediation/code-diffs/03-cmdi-low.php.diff)

The diff was generated with `diff -u --strip-trailing-cr`, so it shows only the real change.

## 6. Retest (Phase F)

| Test | Input | Result |
|---|---|---|
| Original attack | `127.0.0.1; id` | Returns the Invalid input message, no `uid=` (Burp #33, same body as the original attack) |
| Second technique | `127.0.0.1 && whoami` | Rejected, no `www-data` in the output (browser check only, no screenshot) |
| Regression | `127.0.0.1` | Normal ping output |

Evidence: [24-cmdi-retest.png](../../evidence/retesting/24-cmdi-retest.png), [25-cmdi-regression.png](../../evidence/retesting/25-cmdi-regression.png)

**Verification status: fixed.** The original proof of concept is rejected before any command runs, and legitimate use still works.

The Apache error log was not checked after the retest.

## 7. CVSS 3.1

| | Vector | Score | Severity |
|---|---|---|---|
| Command Injection | `CVSS:3.1/AV:N/AC:L/PR:L/UI:N/S:U/C:H/I:H/A:H` | **8.8** | High |

| Metric | Value | Reason |
|---|---|---|
| Attack Vector | Network | Reached by an ordinary HTTP request to port 80 |
| Attack Complexity | Low | One parameter, no special conditions (screenshot 22) |
| Privileges Required | Low | The page needs a logged-in session |
| User Interaction | None | The attacker sends the request directly |
| Scope | Unchanged | The command runs within the web server's own security authority |
| Confidentiality | High | **Potential.** Arbitrary command execution as `www-data` allows reading files that account can read |
| Integrity | High | **Potential.** It allows changing files that account can write |
| Availability | High | **Potential.** It allows disrupting the service |

Demonstrated: execution of an arbitrary command (`id`) as `www-data`. The High ratings follow from what arbitrary command execution as that account allows, and they are potential impact. No data was read or changed. Scores were calculated with the CVSS 3.1 formulas and metric values from the FIRST specification.

## 8. Limitations

- The fix accepts IPv4 addresses only. Hostnames and IPv6 addresses are rejected, which is a functional trade-off.
- Only the Low-level file was patched. The other DVWA levels were not changed.
- The web server still runs a shell for ping, because PHP has no native ping.
- Rejected input is not rate limited or logged.
- The Apache error log was not checked after the retest.
