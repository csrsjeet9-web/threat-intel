# YouTube videos for building "Threat Intelligence Live Updates" (PHP/Laravel)

Researched 2026-12-11 with web search limited to youtube.com. Every URL below came from a search result; none were guessed.
YouTube pages could not be opened, so channel names and years are given only where the title or result showed them. "n/c" means not confirmed.
Watch the **[TOP]** items first.

## 1. Threat intel dashboards and platforms (overall architecture)

| # | Video | Channel / year | What it shows, and the part of the app it helps |
|---|---|---|---|
| 1 | **[TOP]** [Build Your Own Threat Intel Platform (No Budget Required)](https://www.youtube.com/watch?v=ZilC5PZG-1s) | n/c | Builds a do-it-yourself threat intel platform from free feeds. Use it to decide which feeds to pull and how the overall system fits together. |
| 2 | **[TOP]** [I Built a Real-Time Cyber Attack Dashboard Using Free Threat Intelligence Data](https://www.youtube.com/watch?v=_omA5j2GahE) | n/c | A live attack dashboard built on free threat data. It is the closest match to the "live updates" UI. |
| 3 | [Threat Intel Pipeline: Multi-Source Intel & Supabase & N8N → Auto IPS/Firewall Rules & SIEM Queries](https://www.youtube.com/watch?v=TySB-DbWhrE) | n/c | A pipeline that combines several sources, stores the data, and turns it into firewall rules and SIEM queries. Good model for the ingestion, normalisation and export layer. |
| 4 | [Creating a Threat Intelligence Program from Scratch Part 1](https://m.youtube.com/watch?v=p7by_uWzdEg) / [Part 2](https://youtube.com/watch?v=VYDGu4QWUas) | n/c | Process side of threat intel: requirements and who uses it. Helps decide which features and alerts matter. |

## 2. Laravel real-time (Reverb, Livewire, Echo broadcasting)

| # | Video | Channel / year | What it shows, and the part of the app it helps |
|---|---|---|---|
| 5 | **[TOP]** [Getting started with Laravel 11 Reverb, Livewire 3, and Broadcasting](https://www.youtube.com/watch?v=G8xIEejDyDY) | n/c, 2024+ (Laravel 11) | Sets up Reverb, broadcast events and Livewire listeners from scratch. This is the core of pushing new CVEs and IOCs to the browser. |
| 6 | **[TOP]** [Reverb - Real-time communication built-in](https://www.youtube.com/watch?v=Sfy1cpaEPaw) | likely official Laravel, 2024 | Short official overview of Reverb. A quick way to understand the concepts. |
| 7 | [Building a Dynamic Dashboard - Laravel In Practice EP14](https://www.youtube.com/watch?v=9zMQpSg5TLY) | Laravel In Practice series (Laravel News), 2025 | Builds dashboard widgets and stats in a real Laravel app. Helps with the main dashboard page. Its EP17 "Going real-time with Reverb" is on laravel-news.com. |
| 8 | [Realtime with Laravel Reverb](https://www.youtube.com/watch?v=WgirvczpvA8) ([playlist](https://www.youtube.com/playlist?list=PLSX58bozhhb1i2oE3Jysv6RULSgXJan4S)) | n/c | A multi-part Reverb series that goes deeper into channels, auth and Echo. |
| 9 | [Realtime Private Notifications in Laravel 11 with Reverb - Step by Step](https://www.youtube.com/watch?v=Qw5EGcJ_AGE) | n/c, 2024 | Private channels and per-user notifications. Useful for watchlist alerts that only go to one user. |
| 10 | [Deploying a Laravel Project on Forge with Reverb](https://m.youtube.com/watch?v=kifUsELZVA8) | n/c | Running Reverb in production. Helps with deployment and the WebSocket server. |

Note: [Laravel Reverb + Laravel 11 + Livewire 3 It's Super Easy](https://www.youtube.com/watch?v=o8x1SexHWqk) is a shorter alternative to #5.

## 3. Scheduler, queues and Horizon (API polling and ingestion)

| # | Video | Channel / year | What it shows, and the part of the app it helps |
|---|---|---|---|
| 11 | **[TOP]** [Laravel Queue Zero to Hero - Horizon, Dashboard review and production setup](https://www.youtube.com/watch?v=ZreRJq-lRSg) | n/c | Covers queues from start to finish, then Horizon and a production setup. This is the backbone for the feed-fetch jobs. |
| 12 | [Horizon - Beautiful queue monitoring](https://www.youtube.com/watch?v=Lb6V4yQ2B4s) | likely official Laravel | Short tour of the Horizon dashboard. Helps with watching the ingestion workers. |
| 13 | [Laravel Horizon (Dashboard for Redis Queues) with Supervisor in Docker](https://www.youtube.com/watch?v=xYMVyIYTyJc) | n/c | Runs Horizon and Supervisor inside Docker. Helps with the local and production container setup. |
| 14 | [Custom Commands & Scheduled Tasks in Laravel](https://www.youtube.com/watch?v=5hbJronpZIE) | n/c | Artisan commands combined with the scheduler. This is the pattern for commands like `feeds:poll-nvd` run every N minutes. |

## 4. Vulnerability data sources (NVD, CISA KEV, EPSS, OSV)

| # | Video | Channel / year | What it shows, and the part of the app it helps |
|---|---|---|---|
| 15 | **[TOP]** [Jerry Gamblin - Using EPSS for Better Vulnerability Management - DEF CON 32](https://www.youtube.com/watch?v=Lgv11FoNa3w) | DEF CON, 2024 | A practitioner talk on using EPSS alongside KEV. Shows how to design the risk-scoring and prioritisation logic. |
| 16 | [Vulnerability Risk Prioritization with EPSS, KEV, and CVSS metrics (GitLab 17.9)](https://www.youtube.com/watch?v=7-dWwoKfCHw) | GitLab, 2025 | A product demo that combines the three signals in one UI. Gives ideas for the CVE detail and list views. |
| 17 | [How to Use the Exploit Prediction Scoring System (EPSS)](https://www.youtube.com/watch?v=2sWB-1q6ntU) | n/c | How to read EPSS scores and percentiles. Helps with the EPSS enrichment step. |
| 18 | [NIST's National Vulnerability Database Update and the Vulnerability Enrichment Ecosystem](https://www.youtube.com/watch?v=bBunxDmWb0A) | n/c | The state of the NVD and its enrichment backlog. Explains why the app should not depend on NVD alone and should add KEV, OSV and vendor data. |
| 19 | [Tool Review: Open Source Vulnerability Database + OSV API](https://www.youtube.com/watch?v=_pgFVzIKQLQ) | n/c | Walkthrough of the OSV database and its API. Helps with the OSV ingestion source for open-source package CVEs. |
| 20 | [I Built an Automated System to Track Cybersecurity Vulnerabilities](https://www.youtube.com/watch?v=Ai5PXmvqjY0) | n/c | A personal automated vulnerability tracker. Closest match to the CVE alerting feature. |

Also: [Complete Guide to CVE, CVSS, and CPE](https://m.youtube.com/watch?v=jNnWJIxLrY0) covers the data model (CPE matching for watchlists).

## 5. MISP, OpenCTI, STIX/TAXII, IOC enrichment

| # | Video | Channel / year | What it shows, and the part of the app it helps |
|---|---|---|---|
| 21 | **[TOP]** [MISP From Scratch: MISP API Deep Dive (Part 4)](https://www.youtube.com/watch?v=ZmH1Guzu7I0) | n/c (series) | Uses the MISP REST API directly. Helps if the app pulls from or pushes to MISP. [Part 1: Setup and interface tour](https://www.youtube.com/watch?v=1IUuwpvspoU) comes first. |
| 22 | [How to Use Threat Intelligence Feeds With MISP](https://m.youtube.com/watch?v=tu86szd5jYU) | n/c | Turning on and using MISP feeds. Also a model for designing your own feed catalog. |
| 23 | [Installing MISP in less than 10 minutes with Multipass](https://www.youtube.com/watch?v=6bFe02RA9Dc) | n/c | The fastest way to get a MISP test instance for integration work. |
| 24 | **[TOP]** [Install OpenCTI via Docker & your first connectors](https://www.youtube.com/watch?v=qZbiInZoPF0) | n/c | Sets up OpenCTI in Docker and adds connectors. Useful as a reference design (connector model) or as an upstream source. |
| 25 | [My Favorite FREE Threat Intelligence Platform - OpenCTI (Full Install & First Look)](https://www.youtube.com/watch?v=2k4DRScA7Zo) | n/c | Full install and a UI tour. Gives UX ideas for entity and relationship views. |
| 26 | **[TOP]** [STIX & TAXII Explained for Beginners](https://www.youtube.com/watch?v=D1_7LekrEUI) | n/c | A short explainer on the STIX format and the TAXII transport. Helps with designing the data model and import/export. [Introduction To STIX/TAXII 2 Standards](https://www.youtube.com/watch?v=qAb7hL0HQ2M) goes deeper. |
| 27 | [From SOC Analyst to Detection Engineer: Automate IOC Enrichment](https://www.youtube.com/watch?v=7RIpjmGI_I8) | n/c | Automates IOC lookups across enrichment services. Helps with the IOC enrichment jobs (VirusTotal, AbuseIPDB and similar). |

## 6. Building it with Claude Code / AI agents

| # | Video | Channel / year | What it shows, and the part of the app it helps |
|---|---|---|---|
| 28 | **[TOP]** [Getting Started with Laravel Boost](https://www.youtube.com/watch?v=sUtRcpma8iU) | likely official Laravel, 2025 | Laravel Boost (an MCP server plus AI guidelines) gives Claude Code project context. Install it before letting the agent write code. [What's New in Laravel Boost 2.0](https://www.youtube.com/watch?v=8-chNpilRzU) covers the update. |
| 29 | **[TOP]** [Zero to Deployed: Build a Real Laravel App with Claude Code](https://www.youtube.com/watch?v=y8VS6k1rNUw) | n/c | Builds and deploys a full Laravel app with Claude Code. Shows the overall agent workflow. |
| 30 | [My AI Guidelines for Laravel/Filament: March 2026 Update](https://www.youtube.com/watch?v=jCD6LiIDjE8) | likely Laravel Daily, 2026 | Practical CLAUDE.md and guideline rules for Laravel. Helps keep code written by the agent consistent. |
| 31 | [I Hired a 3-Agent AI Team to Build a Laravel Feature in 5 Minutes](https://www.youtube.com/watch?v=LyvQ-6Wkgic) | n/c | A multi-agent workflow (plan, build, review) on a Laravel feature. |
| 32 | [Build a Complete CMS in Laravel Using Claude Code](https://www.youtube.com/watch?v=cJ1TPpjeR6E) | n/c | A long build of a full app with an admin area and CRUD. The same style of work as the feeds and watchlist admin screens. |

## Suggested viewing order
1. #1 and #2 (what the end product looks like), then #26 (STIX/TAXII) and #15 (EPSS/KEV prioritisation).
2. #11 and #14 (polling and ingestion with queues and the scheduler), then #5 and #6 (live push with Reverb and Livewire).
3. #19, #21 and #24 if integrating OSV, MISP or OpenCTI.
4. #28 and #29 before starting the Claude Code build.
