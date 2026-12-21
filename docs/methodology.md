# Methodology

This document explains how the assessment was carried out, which tool was used for what, and the rules used to decide that a vulnerability was real, rated correctly and fixed. The lab environment is described in [architecture.md](architecture.md).

## 1. Approach

Five vulnerabilities in DVWA (Low security level) were taken through the same lifecycle, one at a time:

| Phase | What was done |
|---|---|
| A. Discovery | Located the affected function, captured its request and response in Burp Suite, and identified the user-controlled parameters |
| B. Assessment | Read the server-side source code to find the weakness and the conditions needed to exploit it |
| C. Controlled exploitation | Produced a manual proof of concept using a harmless payload, and captured the raw request and response |
| D. Technical analysis | Explained why the flaw exists, identified the exact vulnerable code or configuration, and separated demonstrated impact from potential impact |
| E. Remediation | Changed the source code or server configuration, kept a copy of the original, and recorded the change as a diff |
| F. Retesting | Repeated the original proof of concept, checked that normal use still works, and recorded the result |
| G. Documentation | Wrote the finding with evidence, a CVSS 3.1 score and a verification status |

The results are in [01-sql-injection](../vulnerabilities/01-sql-injection/README.md), [02-stored-xss](../vulnerabilities/02-stored-xss/README.md), [03-command-injection](../vulnerabilities/03-command-injection/README.md), [04-csrf](../vulnerabilities/04-csrf/README.md) and [05-file-upload](../vulnerabilities/05-file-upload/README.md).

## 2. Tools and what each was used for

| Tool | Purpose in this project |
|---|---|
| Nmap | One full scan of the target to find open ports and exposed services before any testing |
| Burp Suite Community Edition | Intercepting requests, replaying and modifying them, and capturing the raw request and response used as evidence. All exploitation and retesting was manual |
| OWASP ZAP | Passive scanning of the application, used to compare automated findings with the manual results |
| Firefox | The browser used through the Burp or ZAP proxy |
| Linux command line (SSH) | Reading source code, editing files, checking Apache logs, running syntax checks, exporting files |
| Git | Version control of the evidence, code copies, diffs and documentation, with one commit per vulnerability |

## 3. How findings were validated

- **Manual proof first.** A vulnerability was counted as confirmed only after a manual proof of concept worked and the vulnerable code was identified. A scanner alert alone was never counted as a finding.
- **Harmless payloads only.** Proofs of concept were limited to a popup, a fixed text marker, the `id` command and a throwaway password change. Testing stopped at the minimum needed to prove the root cause.
- **Demonstrated versus potential impact.** Every finding says what was actually shown and what is only possible. For example, the SQL injection returned all rows of one query, and anything beyond that is reported as potential impact.
- **Limits are stated.** When an attack could not be fully demonstrated, the write-up says so. The cross-site CSRF attack was blocked by the browser's cookie policy, so the report states that it was not demonstrated and scores it accordingly.

## 4. How a fix was judged

A vulnerability is marked fixed only when both of these are true:

1. The original proof of concept no longer works.
2. The underlying weakness is addressed in the code or configuration, and not just hidden from the page.

Each retest repeated the original attack and then ran a regression test with legitimate input, to confirm the feature still works. Where it applied, the server log was also checked (for example, no new database exceptions after the SQL injection retest). Each patch was checked with `php -l` for syntax errors.

Fixes use the control that addresses the cause: parameterized queries for SQL injection, output encoding for XSS, allow-list validation for command injection, an anti-CSRF token with a current-password check for CSRF, and extension, content and execution controls for file upload. Changing a request method alone was not treated as a CSRF fix.

## 5. Automated scanning

- An unauthenticated passive ZAP baseline was run first, before testing.
- An authenticated passive ZAP scan was run after the fixes. The five vulnerable pages were each opened once and no forms were submitted.
- No active scan was run in the assessment as documented here.
- Scanner alerts were treated as leads, compared with the manual results, and not counted as confirmed unless verified by hand.

The results and the comparison are in the assessment report.

## 6. Severity scoring

- **Standard:** CVSS 3.1. The score for each finding was calculated from the actual lab conditions, with the formulas and metric values from the FIRST specification, and each metric is justified in the write-up.
- **Where impact is uncertain,** two scores are given and labelled: one for what was demonstrated and one for the potential impact. Only the SQL injection needed both, because its demonstrated impact was narrower than what the flaw type allows.
- **Severity bands** follow the CVSS 3.1 scale: Low 0.1 to 3.9, Medium 4.0 to 6.9, High 7.0 to 8.9, Critical 9.0 to 10.0.
- **OWASP Top 10 (2021)** categories were mapped only where they fit directly.

## 7. Evidence and records

- Screenshots are numbered in the order they were taken and named for what they show, for example `22-cmdi-before-remediation.png`. They are stored by purpose in `evidence/`: reconnaissance, baseline scans, vulnerability testing, remediation and retesting.
- Session IDs were redacted from screenshots before they were added to the repository.
- The original and patched versions of every changed file are in `remediation/vulnerable-code/` and `remediation/patched-code/`, and each change is recorded as a unified diff in `remediation/code-diffs/`. Diffs were generated with line-ending differences ignored, so they show only the real change.
- Third-party files are not copied in full where a diff is enough. For example, only the diff is kept for the large shared DVWA include file changed in the XSS fix.
- One original file, the Apache site configuration, was not saved before editing. The copy in the repository is a reconstruction, and the write-up says so.

## 8. Limitations of the method

- One tester, one intentionally vulnerable application, and the Low security level only.
- Manual testing relied on Burp Suite Community Edition. No active scanning was used.
- Exploitation was deliberately limited, so potential impact is reasoned from the code and the flaw type and is not demonstrated.
- Scanner coverage was passive only, and the authenticated scan ran after the fixes, so it could not detect the original flaws.
