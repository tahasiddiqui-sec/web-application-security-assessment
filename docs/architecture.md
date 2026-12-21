# Lab Architecture

This document describes the environment used for the assessment: what runs where, how it is connected, and what was checked to keep it isolated.

## 1\. Overview

Two virtual machines on a private VMware NAT network, hosted on one Windows laptop:

* **Attacker / assessment machine:** Kali Linux, running the testing tools.
* **Target:** a small Debian server running DVWA (Damn Vulnerable Web Application).

The vulnerable application runs only inside this private network. Nothing in this project was tested against a real website or third-party system.

```mermaid
flowchart LR
    W\["Windows 11 host<br/>VMware Workstation Pro"]
    subgraph NAT\["VMnet8 NAT network 192.168.255.0/24"]
        K\["Kali Linux VM<br/>192.168.255.129"]
        T\["dvwa-target VM<br/>192.168.255.134<br/>Apache, PHP, MariaDB, DVWA"]
    end
    K -->|"HTTP 80 via Burp / ZAP proxy, Nmap"| T
    W -->|"SSH / SCP"| T
```

## 2\. Components

|Component|Details|
|-|-|
|Host|Windows 11, 16 GB RAM, VMware Workstation Pro 26H1|
|Attacker VM|Kali Linux 2026.3, 4 GB RAM, 2 CPUs, `eth0` 192.168.255.129|
|Target VM|Debian 13, 1 GB RAM, `ens33` 192.168.255.134|
|Target stack|Apache, MariaDB, PHP 8.4.29, DVWA at `/var/www/html/DVWA`|
|Network|VMware `VMnet8`, NAT mode, 192.168.255.0/24, addresses assigned by DHCP|
|Application URL|`http://192.168.255.134/DVWA/`|
|Security level|DVWA set to Low, which is the level assessed and patched|

The VMs were allocated 5 GB of the host's 16 GB of memory. Other lab VMs (a Wazuh SIEM, an Active Directory lab and a Splunk instance) were kept powered off for the project.

The tools used on the Kali VM are described in [methodology.md](methodology.md). ZAP listens on port 8090 because Burp already uses 8080 on the same machine.

## 3\. Isolation and verification

|Check|Result|Evidence|
|-|-|-|
|Attacker reaches the target|Yes. DVWA loads in the Kali browser at 192.168.255.134|[01-dvwa-security-low.png](../evidence/reconnaissance/01-dvwa-security-low.png)|
|Ports exposed by the target|A full Nmap scan found only 22/tcp (SSH) and 80/tcp (HTTP). MariaDB is not exposed to the network|[02-nmap-reconnaissance.png](../evidence/reconnaissance/02-nmap-reconnaissance.png)|
|Inbound access from outside the host|None. The VMware NAT configuration (`vmnetnat.conf`) has no active entries in `\[incomingtcp]` or `\[incomingudp]`, so no outside machine can reach the target through the host. Checked 21 Dec 2026|[42-nat-isolation-check.png](../evidence/reconnaissance/42-nat-isolation-check.png)|
|Traffic path during testing|Kali browser, then the Burp or ZAP proxy, then the target on port 80|[03-burp-proxy-history.png](../evidence/reconnaissance/03-burp-proxy-history.png)|

The Windows host can also reach the target over the VMnet8 virtual adapter, which is how SSH and SCP were used to inspect and edit the source code and to export files for the repository.

## 4\. Snapshots

* A clean snapshot of the target, taken before the web stack was installed.
* `dvwa-installed-baseline`, taken after DVWA was installed and working, before any testing or patching.

## 5\. Working rules

* Only the lab target was tested. No real websites, third-party systems or networks were scanned or attacked.
* Proofs of concept were harmless: a popup, a fixed text marker, the `id` command and a throwaway password change. No data, credentials or session tokens were collected.
* Screenshots that showed a session ID had it redacted before they were added to the repository.

## 6\. Limitations of this setup

* The target is intentionally vulnerable and has no host-based protection such as a firewall or intrusion prevention.
* The target uses plain HTTP. HTTPS was not configured.
* The target can make outbound connections to the internet through NAT (a TCP connection to an external host succeeded on 21 Dec 2026). The isolation verified here is inbound only: no outside machine can reach the target.
* SSH on port 22 is open on the target for administration.

