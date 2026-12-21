# 05 - Unrestricted File Upload (DVWA, Low security level)

| Item | Value |
|---|---|
| Affected component | Upload page, `POST /DVWA/vulnerabilities/upload/`, file field `uploaded` |
| Vulnerable file | `/var/www/html/DVWA/vulnerabilities/upload/source/low.php` |
| Related configuration | Apache virtual host `/etc/apache2/sites-enabled/000-default.conf` |
| Weakness | CWE-434, Unrestricted Upload of File with Dangerous Type |
| OWASP Top 10 | A04:2021 Insecure Design |
| Authentication needed | Yes, a logged-in DVWA session |
| Tested on | Dec 2026, isolated VMware NAT lab |
| Final status | **Fixed and retested** (see section 6) |

## 1. Summary

The upload function saves any file the client sends, under the name the client gives it, in a folder that Apache serves and executes. In the lab, a harmless PHP file was accepted and then requested by URL, and the server ran it. This shows that the flaw is more than file storage: uploaded code executes on the server. The fix has two layers. Apache no longer executes or serves scripts from the upload folder, and the application now accepts only real images, with a server-generated filename.

## 2. Discovery (Phase A)

The form sends `POST /DVWA/vulnerabilities/upload/` as `multipart/form-data`. The body contains:
- `MAX_FILE_SIZE=100000`, which is enforced only by the browser.
- The file field `uploaded`, with a client-supplied `filename=` and `Content-Type:`.
- `Upload`.

A baseline upload of a harmless 1x1 PNG (70 bytes) succeeded, and the page reported the saved path under `hackable/uploads/`. The session ID is redacted in the screenshot.

Evidence: [34-upload-baseline-request.png](../../evidence/vulnerability-testing/34-upload-baseline-request.png)

## 3. Assessment (Phase B)

The original `low.php` (19 lines) does two things:
1. It runs `basename()` on the client-supplied filename. This blocks path traversal (`../`) only.
2. It calls `move_uploaded_file()` to place the file in `hackable/uploads/`.

There is no extension check, no content or MIME check and no size check. The client chooses the filename and the extension.

Evidence: [35-upload-vulnerable-code.png](../../evidence/vulnerability-testing/35-upload-vulnerable-code.png)

Server configuration at the time: no Apache configuration and no `.htaccess` restricted execution in `hackable/uploads/` (a search of `sites-enabled`, `conf-enabled` and the folder found nothing). The folder is owned by `www-data` and writable by the application.

**Root cause:** the application trusts the client for the filename, type and content, and stores the result where the web server will run it.

## 4. Controlled exploitation (Phase C)

Test file: `upload-test.php`, a single line that prints a fixed marker and does nothing else:

```php
<?php echo "UPLOAD-TEST-MARKER-" . (6*7); ?>
```

No web shell was created or used.

1. The file was uploaded through the form and accepted. Burp request #27 shows `filename=upload-test.php` and a success message. The session ID is redacted.
2. The file was then requested directly at `/DVWA/hackable/uploads/upload-test.php`. The page printed **`UPLOAD-TEST-MARKER-42`**. The value 42 is computed by PHP (6*7), which shows that Apache executed the uploaded code instead of returning it as text.

Evidence: [36a-upload-poc-request.png](../../evidence/vulnerability-testing/36a-upload-poc-request.png) (upload request and response), [36-upload-poc-execution.png](../../evidence/vulnerability-testing/36-upload-poc-execution.png) (browser output)

**Demonstrated impact:** an attacker-supplied PHP file was accepted and executed by the server, which is code execution on the server as the web server account.

**Not demonstrated (potential impact only):** only the fixed marker was printed. No commands were run, no files were read or changed, and no data was collected.

## 5. Remediation (Phase E)

The fix has two layers, so a failure of one does not leave the application open.

**Layer 1: server configuration.** A `<Directory>` block for the upload folder was added to the Apache virtual host:

```apache
<Directory /var/www/html/DVWA/hackable/uploads>
    php_admin_flag engine off
    <FilesMatch "\.(php|php[0-9]|phtml|pht|phar)$">
        Require all denied
    </FilesMatch>
</Directory>
```

- `php_admin_flag engine off` turns off PHP execution in this folder.
- The `FilesMatch` rule denies requests for PHP-type files there, so they are neither run nor served.
- The block goes in the virtual host because `AllowOverride None` is set globally, which means a `.htaccess` file in the folder would have been ignored.
- `apache2ctl configtest` returned `Syntax OK`, and the change was applied with a reload.

Verification: requesting the earlier `upload-test.php` URL now returns **403 Forbidden**.

Evidence: [37-upload-config-fix-retest.png](../../evidence/remediation/37-upload-config-fix-retest.png)

**Layer 2: application code.** `low.php` (original preserved as a backup, 511 bytes) was patched. The patched file is 37 lines and now:
- Allows only the extensions `jpg`, `jpeg`, `png` and `gif`.
- Validates the file content with `getimagesize()`, so the file must actually be an image.
- Generates the saved filename on the server with `uniqid()`. The client's filename is no longer trusted at all.

`php -l` reports no syntax errors.

Evidence: [38-upload-patched-code.png](../../evidence/remediation/38-upload-patched-code.png)

Code: [vulnerable low.php](../../remediation/vulnerable-code/upload-low.php), [patched low.php](../../remediation/patched-code/upload-low.php), [vulnerable Apache config](../../remediation/vulnerable-code/apache-000-default.conf), [patched Apache config](../../remediation/patched-code/apache-000-default.conf)

Diffs: [05-upload-low.php.diff](../../remediation/code-diffs/05-upload-low.php.diff) (44 lines), [05-apache-000-default.conf.diff](../../remediation/code-diffs/05-apache-000-default.conf.diff) (14 lines, only the added `<Directory>` block)

**Note on the Apache "vulnerable" file:** no copy of the original `000-default.conf` was saved before it was edited. The first edit attempt placed the block in the wrong position and caused a syntax error, so the whole file was rewritten with the corrected content (the Debian default comment lines were dropped, and every functional directive was kept). The "vulnerable" copy in the repository is therefore a **reconstruction**: the live file minus the added block. The diff accurately shows the added block, but the reconstructed original is not a byte-for-byte copy.

## 6. Retest (Phase F)

| Test | Result |
|---|---|
| Layer 1: request the earlier `upload-test.php` | 403 Forbidden |
| Layer 2: upload `upload-test.php` again | Rejected: `Your image was not uploaded. Allowed file types: jpg, jpeg, png, gif.` The extension check fires first |
| Regression: upload the legitimate `baseline.png` | Accepted and saved under a random server-generated name (`.../hackable/uploads/6b2782db55ec36.71702034.png`) |

Evidence: [39-upload-retest-rejected.png](../../evidence/retesting/39-upload-retest-rejected.png), [40-upload-regression.png](../../evidence/retesting/40-upload-regression.png)

**Verification status: fixed.** The original upload is rejected by the application, and execution in the upload folder is blocked by the server even if a script reached it.

## 7. CVSS 3.1

| | Vector | Score | Severity |
|---|---|---|---|
| File Upload | `CVSS:3.1/AV:N/AC:L/PR:L/UI:N/S:U/C:H/I:H/A:H` | **8.8** | High |

| Metric | Value | Reason |
|---|---|---|
| Attack Vector | Network | Upload and execution are plain HTTP requests |
| Attack Complexity | Low | No special conditions; the file was accepted and run (screenshots 36, 36a) |
| Privileges Required | Low | The upload page needs a logged-in session |
| User Interaction | None | The attacker uploads and requests the file directly |
| Scope | Unchanged | Code runs inside the web server's own security authority |
| Confidentiality | High | **Potential.** Code execution as `www-data` allows reading what that account can read |
| Integrity | High | **Potential.** It allows changing what that account can write |
| Availability | High | **Potential.** It allows disrupting the service |

Demonstrated: a PHP file was uploaded and executed. The High ratings follow from what code execution as the web server account allows, and they are potential impact. Only a fixed marker was printed. Scores were calculated with the CVSS 3.1 formulas and metric values from the FIRST specification.

## 8. Limitations

- Uploaded files are still stored inside the web root. Execution is blocked by the Apache configuration and the code validation, but storing uploads outside the web root would be stronger and is a future improvement.
- The retest used the original `.php` file, which the extension check rejects first. A non-image file renamed with an allowed extension was not tested, so the `getimagesize()` content check was not exercised separately.
- A server-side file size limit is not among the changes. `MAX_FILE_SIZE` in the form is enforced by the browser only.
- The Apache "vulnerable" file is a reconstruction (see section 5).
- Only the Low-level file was patched.
