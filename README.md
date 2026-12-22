# Web Application Vulnerability Assessment & Remediation Lab

Five web application vulnerabilities found, exploited in a controlled way, fixed in source code or server configuration, and retested. The target is DVWA (Damn Vulnerable Web Application) running in an isolated virtual lab.

**At a glance:** 5 vulnerabilities validated by hand · 2 High and 3 Medium by demonstrated impact (CVSS 3.1) · 5 fixed and retested

**Jump to:** [Findings](#findings) · [Evidence](#evidence) · [Reproducing the lab](#reproducing-the-lab) · [Full report](docs/vulnerability-assessment-report.md)

## Tech Stack

| Area | Used |
|------|------|
| Lab | VMware Workstation Pro, Kali Linux 2026.3, Debian 13 |
| Target | DVWA, Apache 2.4, PHP 8.4, MariaDB |
| Testing | Nmap, Burp Suite Community Edition, OWASP ZAP |
| Standards | CVSS 3.1, OWASP Top 10 (2021), CWE |
| Documentation | Git, Markdown, Mermaid |

## Lab Architecture

```mermaid
flowchart TB
    net(("Internet"))
    subgraph win["Windows 11 host (VMware Workstation)"]
        admin["Host terminal and browser"]
        subgraph nat["VMnet8 NAT network 192.168.255.0/24, no port forwarding"]
            kali["Kali Linux VM (attacker)<br/>Nmap, Burp Suite, ZAP"]
            target["Debian 13 VM (target)<br/>Apache, PHP, MariaDB, DVWA"]
        end
    end
    kali -->|"Scanning and testing"| target
    admin -->|"SSH and HTTP"| target
    target -.->|"Outbound only"| net

    classDef attacker fill:#fde8e8,stroke:#c0392b,color:#1a1a1a
    classDef victim fill:#e8f1fd,stroke:#2c6fbb,color:#1a1a1a
    classDef hostbox fill:#f0f0f0,stroke:#555555,color:#1a1a1a
    class kali attacker
    class target victim
    class admin hostbox
```

- **Network:** VMware NAT with no port forwarding, so outside machines cannot reach the target. Outbound traffic from the target is not restricted.
- **Attacker:** Kali Linux VM (4 GB RAM, 2 CPUs).
- **Target:** Debian 13 VM (1 GB RAM) with Apache 2.4, PHP 8.4, MariaDB and DVWA.
- **Exposed services:** Nmap found only 22/tcp and 80/tcp open. MariaDB was not exposed.

## Findings

| # | Vulnerability | CWE / OWASP | CVSS 3.1 | Severity | Demonstrated | Fix |
|---|---------------|-------------|----------|----------|--------------|-----|
| 1 | [SQL Injection](vulnerabilities/01-sql-injection/README.md) | CWE-89 / A03 | 4.3 (potential 8.1) | Medium (potential High) | All five user records returned | Prepared statement |
| 2 | [Stored XSS](vulnerabilities/02-stored-xss/README.md) | CWE-79 / A03 | 5.4 | Medium | Script persisted and ran on reload | Output encoding |
| 3 | [OS Command Injection](vulnerabilities/03-command-injection/README.md) | CWE-78 / A03 | 8.8 | High | `id` ran as `www-data` | IPv4 allow-list and argument escaping |
| 4 | [CSRF](vulnerabilities/04-csrf/README.md) | CWE-352 / A01 | 5.3 | Medium | Password changed with no token or current password | POST, token and current password check |
| 5 | [Unrestricted File Upload](vulnerabilities/05-file-upload/README.md) | CWE-434 / A04 | 8.8 | High | Uploaded PHP marker file executed | Content validation, random filenames, execution disabled |

All five original attacks failed when retested. Legitimate use of each feature was also checked after its fix.

The CSRF cross-site proof of concept was blocked by the browser's `SameSite=Strict` session cookie. The server-side weakness was shown with a same-site request, and cross-site exploitation is not claimed.

## Evidence

Two examples are shown here. Each write-up links its full evidence.

### Command Injection

**Before:** input `127.0.0.1; id` returns the web server account.

![Burp Suite showing the injected id command output](evidence/vulnerability-testing/22-cmdi-before-remediation.png)

**After:** the same request is rejected.

![Burp Suite showing the invalid input message](evidence/retesting/24-cmdi-retest.png)

### File Upload

**Before:** an uploaded PHP marker file executes.

![Uploaded PHP marker file executing](evidence/vulnerability-testing/36-upload-poc-execution.png)

**After:** the same file is rejected.

![The same upload rejected after the fix](evidence/retesting/39-upload-retest-rejected.png)

## Method

Each vulnerability followed the same cycle:

1. **Discover** the input and inspect the request.
2. **Assess** the source code to find the root cause.
3. **Exploit** it manually with the least impact needed to prove it.
4. **Remediate** in code or server configuration.
5. **Retest** the original attack and check normal behaviour.
6. **Document** evidence, CVSS score and remaining limits.

Two passive OWASP ZAP scans were also run: an unauthenticated baseline before remediation and an authenticated one after it. The authenticated scan reported 10 alerts (0 High, 3 Medium, 4 Low, 3 Informational). Scanner alerts were not treated as confirmed findings without manual checks.

![OWASP ZAP alerts from the authenticated passive scan](evidence/baseline-scans/41-zap-authenticated-alerts.png)

## What I Learned

- Browser-side limits such as `maxlength` and `MAX_FILE_SIZE` can be bypassed, so validation belongs on the server.
- Escaping input for SQL does not protect HTML output. Each output context needs its own encoding.
- A `SameSite` cookie can block a cross-site request while the server-side CSRF flaw remains.
- With `AllowOverride None`, a `.htaccess` file has no effect, so the upload restriction went into the Apache site configuration.

## Reproducing the Lab

**Warning:** DVWA is deliberately vulnerable. Run it only in an isolated lab and never expose it to the internet.

<details>
<summary><b>Show setup steps, test inputs and patch locations</b></summary>

### Setup

1. Create two virtual machines on the same NAT network: Kali Linux and a minimal Debian 13 server.
2. On the Debian VM, install DVWA by following the [official DVWA instructions](https://github.com/digininja/DVWA).
3. Confirm no port forwarding is configured for the NAT network.
4. Take a snapshot of the target before testing.
5. From Kali, open `http://<target-ip>/DVWA/`, log in with the DVWA lab account and set the security level to **Low**.
6. Point the Kali browser at the Burp Suite proxy.

### Test Inputs

Use these only against your own lab.

| Module | Input |
|--------|-------|
| SQL Injection | `1' OR '1'='1` in the user ID field |
| Stored XSS | `<script>alert('XSS-lab')</script>` as a guestbook message |
| Command Injection | `127.0.0.1; id` in the IP field |
| CSRF | Change the password and inspect the request for a token |
| File Upload | A PHP file that only prints a marker string |

### Applying the Fixes

Back up each original file first. Paths are relative to the DVWA folder unless shown in full.

| Target file | Patched file | Diff |
|-------------|--------------|------|
| `vulnerabilities/sqli/source/low.php` | [sqli-low.php](remediation/patched-code/sqli-low.php) | [diff](remediation/code-diffs/01-sqli-low.php.diff) |
| `dvwa/includes/dvwaPage.inc.php` | apply the diff by hand | [diff](remediation/code-diffs/02-stored-xss-dvwaPage.inc.php.diff) |
| `vulnerabilities/exec/source/low.php` | [cmdi-low.php](remediation/patched-code/cmdi-low.php) | [diff](remediation/code-diffs/03-cmdi-low.php.diff) |
| `vulnerabilities/csrf/source/low.php` | [csrf-low.php](remediation/patched-code/csrf-low.php) | [diff](remediation/code-diffs/04-csrf-low.php.diff) |
| `vulnerabilities/csrf/index.php` | [csrf-index.php](remediation/patched-code/csrf-index.php) | [diff](remediation/code-diffs/04-csrf-index.php.diff) |
| `vulnerabilities/upload/source/low.php` | [upload-low.php](remediation/patched-code/upload-low.php) | [diff](remediation/code-diffs/05-upload-low.php.diff) |
| `/etc/apache2/sites-enabled/000-default.conf` | [apache-000-default.conf](remediation/patched-code/apache-000-default.conf) | [diff](remediation/code-diffs/05-apache-000-default.conf.diff) |

Check PHP files with `php -l`, and check Apache with `apache2ctl configtest` before reloading. DVWA changes over time, so compare with the diffs before overwriting a file.

</details>

## Repository Structure

```text
docs/              architecture, methodology, assessment report, remediation summary
vulnerabilities/   one write-up per vulnerability
remediation/       vulnerable code, patched code and diffs
evidence/          screenshots of reconnaissance, scans, testing, fixes and retests
reports/           final assessment report
```

## Limitations

- DVWA is a training application, so results do not reflect a production system.
- Only the Low security level was assessed and patched.
- No active scan was run.
- Command injection validation accepts IPv4 addresses only.
- The stored XSS fix covers the guestbook only.
- Uploaded files are still stored inside the web root, with execution disabled.
- The "original" Apache configuration in this repository was reconstructed, as no backup was taken before editing.

## Future Improvements

- Store uploads outside the web root.
- Add security headers and reduce version disclosure.
- Add anti-CSRF tokens to the other forms.
- Run an authenticated active scan and verify the results.

## Documentation

- [Final assessment report](reports/final-assessment-report.md)
- [Vulnerability assessment report](docs/vulnerability-assessment-report.md)
- [Remediation summary](docs/remediation-summary.md)
- [Methodology](docs/methodology.md)
- [Architecture](docs/architecture.md)

## Credits

The files in `remediation/` are derived from [DVWA](https://github.com/digininja/DVWA), which is licensed under GPL-3.0.
