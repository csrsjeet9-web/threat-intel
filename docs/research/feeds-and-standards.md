# Threat Intelligence Live Updates: data sources and standards

Research date: 11 Dec 2026. Scope: data sources and standards only (the app is PHP/Laravel).

Verification key:
- **[V]** I confirmed this on the provider's page or in a reliable report during this research.
- **[K]** This comes from prior knowledge and I could not re-check it this session. Some official pages could not be fetched (nvd.nist.gov was blocked by the sandbox proxy; cisa.gov/subscribe and mycert.org.my returned errors). Check these items before relying on them.
- **[?]** Unverified or unclear. Check before use.

---

## 1. Key 2025-2026 changes that affect the design

| Change | What happened | Impact on the app |
|---|---|---|
| **NVD enrichment triage** (NIST, effective 15 Apr 2026) [V] | NIST now enriches only (a) CVEs in CISA KEV (target: within 1 business day), (b) software used by the US federal government, and (c) EO 14028 "critical software". Other CVEs are still listed, but labelled "Lowest Priority - not scheduled". Unenriched CVEs published before 1 Mar 2026 moved to "Not Scheduled". NIST no longer adds its own CVSS score when the CNA already gave one, and it reanalyses modified CVEs only when the change is material. CVE statuses were relabelled. | Do not rely on NVD alone for CVSS, CWE or CPE. Fall back to CNA scores (cvelistV5), the CISA ADP container (Vulnrichment), and GHSA/OSV. Show `vulnStatus` in the UI. |
| **CVE Program / MITRE contract** [V] | In Apr 2025 the contract nearly lapsed. CISA extended it by 11 months, to 16 Mar 2026, and board members set up the **CVE Foundation**. In Mar 2026, reports said CISA and MITRE had renegotiated the contract and that CVE funding had moved into a protected CISA budget line. The duration was not disclosed [? exact term]. | The CVE list is stable for now. Still, ingest from more than one source (cvelistV5 plus OSV/GHSA) in case the program is disrupted again. |
| **abuse.ch Auth-Key** [V] | Every abuse.ch platform now needs a free `Auth-Key` HTTP header for API and data downloads. It became mandatory on 30 Jun 2025, and unauthenticated users were rate-limited before that. abuse.ch now belongs to Spamhaus. Its terms make **URLhaus, ThreatFox and MalwareBazaar non-commercial only**: commercial use needs a Spamhaus subscription. **Feodo Tracker, SSLBL and YARAify are CC0.** | Register at auth.abuse.ch. Store the key in `.env`. If the app is commercial, budget for a licence or leave out the three restricted feeds. |
| **CISA alert distribution** [V] | On 12 May 2025, CISA announced that routine updates (KEV additions, ICS notices) would move to X and email only. After pushback it paused the plan within days. Web pages, RSS and the GitHub KEV mirror still run. | Treat CISA RSS as a source that could break. Use the KEV JSON or the cisagov/kev-data GitHub mirror as the primary source. |
| **EPSS v4** [V] | Released Mar 2025, with scores published daily. Scores changed noticeably from v3. | Store the model version (`model_version` in the response) with each score. |
| **CVSS 4.0** [K] | FIRST published it on 1 Nov 2023. CNAs and NVD now issue both v3.1 and v4.0 scores. | Store `cvssMetricV40`, `V31` and `V2` separately. Show v4.0 when present and fall back to v3.1. |
| **CSAF 2.1** [V] | Reached OASIS Committee Specification 01 on 9 Nov 2026. It is not yet an OASIS Standard. CSAF 2.0 is still the version in production use and is also ISO/IEC 20153 [K]. | Parse 2.0 now and design the parser to accept 2.1. |
| **ATT&CK v20** [V] | Released 13 Oct 2026, and the data is at v20.1. ATT&CK ships two releases a year (around April and October) [K]. | Re-sync the STIX bundle twice a year. |

---

## 2. Vulnerability sources

| Source | Endpoint / URL | Auth | Rate limit | Format | Cadence | Licence / terms | Free |
|---|---|---|---|---|---|---|---|
| **NVD CVE API 2.0** | `https://services.nvd.nist.gov/rest/json/cves/2.0` [K]; change history at `/rest/json/cvehistory/2.0` [K] | Optional free API key, sent in the `apiKey` request header [K]. Request one at nvd.nist.gov/developers/request-an-api-key. | No key: 5 requests per rolling 30 s. With key: 50 requests per 30 s. NIST also recommends sleeping about 6 s between requests [K]. | JSON (CVE API 2.0 schema). `resultsPerPage` max is 2000 [K]. | Continuous | US Government public data, free to use. NVD asks for a "not endorsed by NVD" notice [K]. | Yes |
| NVD polling pattern | Send `lastModStartDate` and `lastModEndDate` together, in ISO-8601 with an offset. The range can be **at most 120 days** [K]. Page with `startIndex`. Poll no more than every 2 h, as NIST recommends [K]. | | | | | | |
| **CVE.org / CVE Services** | `https://cveawg.mitre.org/api/` [?]. Public read of single records via `/api/cve/{CVE-ID}` [?]. | Writes need CNA credentials. Public reads appear to need none [?]. | Not published [?] | CVE JSON 5.x | Real time | CVE Program Terms of Use: free to use and copy, with attribution [K] | Yes |
| **CVEProject/cvelistV5** (GitHub) | `github.com/CVEProject/cvelistV5`. Records are in `cves/YYYY/NNxxx/`. A daily baseline zip and hourly delta zips are published as Releases [V]. `deltaLog.json` and `delta.json` sit at the repo root [K]. | None for public clones. GitHub API limits apply. | GitHub limits | CVE Record Format 5.0 / 5.1 / 5.x. Check `dataVersion` per record [V]. | Synced from CVE Services about every 7 min [V] | CVE ToU [V] | Yes |
| **CISA KEV** | `https://www.cisa.gov/sites/default/files/feeds/known_exploited_vulnerabilities.json` (also `.csv`) [K]. Mirror: `github.com/cisagov/kev-data` (JSON, CSV, schema) [V]. | None | None stated | JSON with `catalogVersion`, `dateReleased` and `vulnerabilities[]` (cveID, vendorProject, product, dateAdded, dueDate, knownRansomwareCampaignUse, cwes, ...) [K] | When CISA adds entries, usually US weekday business hours. The GitHub mirror follows within minutes [V]. | **CC0** [V] | Yes |
| **FIRST EPSS** | `https://api.first.org/data/v1/epss` [V]. Full daily CSV: `https://epss.empiricalsecurity.com/epss_scores-YYYY-MM-DD.csv.gz` [?]. Older docs use the `epss.cyentia.com` host [K]. | None | Not stated on the page [?]. Use the bulk CSV for whole-catalogue loads. | JSON. Params: `cve` (comma list, up to 2000 characters), `date`, `days`, `epss-gt`, `percentile-gt`, `scope=time-series` (30 days) [V]. Default `limit` 100, with `offset`. | Daily | FIRST terms: free to use, attribution requested [K] | Yes |
| **CISA Vulnrichment** | `github.com/cisagov/vulnrichment`. The same data is in the CVE record's `adp` container, with provider "CISA-ADP" [V]. | None | GitHub limits | CVE JSON 5 ADP container. Contains SSVC v2.0.3 decision points (Exploitation, Automatable, Technical Impact), plus CVSS/CWE for some CVEs and a KEV block. CPE strings stopped after 10 Dec 2024 [V]. | Continuous [?] | **CC0-1.0** [V] | Yes |
| **OSV.dev** | `POST https://api.osv.dev/v1/query`, `/v1/querybatch`, `GET /v1/vulns/{id}` [K]. Bulk data: `gs://osv-vulnerabilities` (`https://storage.googleapis.com/osv-vulnerabilities/`), with per-ecosystem `all.zip` and a newest-first `modified_id.csv` for incremental sync [V]. | None | "Currently no limit" [V]. Responses are capped at 32 MiB on HTTP/1.1. Use HTTP/2 for large responses [V]. | OSV schema JSON. Ecosystem name for PHP: `Packagist` [K]. | Data at most 15 min stale, 99.5% of the time [V] | Infrastructure is Apache-2.0. Each record keeps its upstream licence (e.g. GHSA is CC-BY-4.0) [K]. | Yes |
| **GitHub Security Advisories (REST)** | `GET https://api.github.com/advisories`, `/advisories/{ghsa_id}` [V] | Optional: fine-grained PAT or app token, no scopes needed [V] | 60 requests/h unauthenticated, 5,000/h with a token [K] | JSON. Filters: `ecosystem=composer`, `modified`, `published`, `updated`, `type` (reviewed/unreviewed/malware), `cve_id`, `severity`, `epss_percentage`. `per_page` max 100, cursor paging via the Link header [V]. Bulk copy: `github.com/github/advisory-database` (OSV format) [K]. | Continuous | Advisory database is **CC-BY-4.0** [K] | Yes |
| **Packagist security advisories** | `GET https://packagist.org/api/security-advisories/?updatedSince=<unix>` or `?packages[]=vendor/pkg` [V] | None | No set limit. Send a User-Agent with contact details, keep to 10 or fewer concurrent requests, and avoid :00 schedules [V]. | JSON: `advisories{pkg:[{advisoryId, cve, affectedVersions, sources[], reportedAt, severity}]}` [V] | Continuous | Combines GHSA, maintainer advisories and FriendsOfPHP [V] | Yes |
| **FriendsOfPHP/security-advisories** | `github.com/FriendsOfPHP/security-advisories` (one YAML file per advisory) [K] | None | GitHub limits | YAML | Ad hoc | Public domain / unlicence [?] | Yes |

---

## 3. IOC and threat feeds

| Source | Endpoint | Auth | Limits | Format | Cadence | Licence / redistribution | Free |
|---|---|---|---|---|---|---|---|
| **URLhaus** (abuse.ch) | API `https://urlhaus-api.abuse.ch/v1/` [K]. CSV/JSON dumps listed at urlhaus.abuse.ch/api [V] | `Auth-Key` header, mandatory since 30 Jun 2025 [V] | "Fair use", no published numbers. Bulk harvesting is banned [V]. | JSON, CSV, text | Dumps every 5 min [K] | **Non-commercial only.** Commercial use needs a Spamhaus subscription. No derivative works without consent. No AI training [V]. | Free for non-commercial use |
| **ThreatFox** | `https://threatfox-api.abuse.ch/api/v1/` (POST JSON, e.g. `query: get_iocs, days: 1`) [K] | Auth-Key [V] | Fair use [V] | JSON, CSV, MISP, STIX? [?] | Continuous | Non-commercial only [V] | As above |
| **MalwareBazaar** | `https://mb-api.abuse.ch/api/v1/` [K] | Auth-Key [V] | Fair use [V] | JSON | Continuous | Non-commercial only [V] | As above |
| **Feodo Tracker** | `https://feodotracker.abuse.ch/downloads/ipblocklist.json` (also `.csv`, `.txt`) [K] | Auth-Key for the API. Plain downloads may not need it [?]. | Fair use | JSON, CSV | Every 5 min [K] | **CC0**, commercial use OK [V] | Yes |
| **AlienVault OTX** (LevelBlue) | `https://otx.alienvault.com/api/v1/pulses/subscribed?modified_since=<ISO>` [K] | `X-OTX-API-KEY` header, free account [K] | Not clearly published [?] | JSON pulses (with indicators). STIX/TAXII also offered [K]. | Continuous | OTX terms: free; check them before republishing [?] | Yes |
| **MISP** | Run your own instance. REST API `/events/restSearch`, `/attributes/restSearch` with the `Authorization: <key>` header [K]. Public feeds are listed in MISP's defaults.json, e.g. CIRCL OSINT feed `https://www.circl.lu/doc/misp/feed-osint` [V]. | Instance API key | Self-hosted | MISP JSON, CSV, free text [V]. Can export STIX 2.1 [K]. | Per feed | Software is AGPL-3.0 [K]. Each feed has its own licence; CIRCL OSINT is labelled TLP:CLEAR [K]. | Yes |
| **OpenCTI** (Filigran) | Self-hosted GraphQL API. Can also serve data as a TAXII 2.1 server [V]. | Token | Self-hosted | STIX 2.1 knowledge graph [V] | n/a | Community Edition Apache-2.0. Enterprise Edition is under a separate licence [V]. | CE free |
| **AbuseIPDB** | `https://api.abuseipdb.com/api/v2/check`, `/blacklist`, `/reports` [K] | `Key` header, free account [K] | Free "Standard" plan per day: check 1,000, reports 100, **blacklist 5** (capped at 10k IPs), report 1,000. Responses include `X-RateLimit-*` and `Retry-After` headers [V]. | JSON, plain text | Live | Terms not checked. The free tier probably forbids commercial redistribution [?]. | Yes, limited |
| **GreyNoise Community** | `GET https://api.greynoise.io/v3/community/{ip}`, with the key in the `key` header [V] | Optional. API keys go only to accounts with a business email [V]. | Unauthenticated: 10 lookups/day. Free account: 50 lookups/week [V] | JSON (noise, riot, classification, name, last_seen) [V] | Live | Terms not checked [?] | Yes, very limited |
| **Shodan InternetDB** | `https://internetdb.shodan.io/{ip}` [V] | None [V] | "Much higher" than the main API. No number given [V]. | JSON (ports, vulns, hostnames, cpes, tags) [V] | Weekly [V] | **Non-commercial.** OK for internal use, not for products you sell [V]. | Yes |
| **VirusTotal Public API v3** | `https://www.virustotal.com/api/v3/...` with the `x-apikey` header [K] | Free key | **4 requests/min, 500/day** [V] | JSON | Live | **Not allowed in commercial products or services, or in business workflows that don't contribute files.** Multiple accounts are not allowed [V]. | Personal/research use only |
| **Spamhaus DROP** | `https://www.spamhaus.org/drop/drop_v4.json`, `drop_v6.json`, `asndrop.json`. EDROP was merged into DROP in 2024 [K/partly V] | None | Fair use. Don't fetch more than about once an hour [?] | JSON lines, text | About daily | Free. Spamhaus keeps copyright and database rights, the terms grant no licence, and redistribution isn't addressed [V]. Ask before republishing. | Yes |
| **PhishTank** (Cisco Talos) | `http://data.phishtank.com/data/<app_key>/online-valid.json.bz2` (also CSV, XML, PHP-serialized) [V] | App key needed for automated fetches. New registrations have reportedly been closed at times [?]. | Without a key: a few downloads a day. With a key: HEAD/ETag checks are free [V]. Send a descriptive User-Agent [V]. | JSON, CSV, XML | **Hourly** [V] | Terms not checked [?] | Yes |
| **OpenPhish Community** | `https://raw.githubusercontent.com/openphish/public_feed/refs/heads/main/feed.txt` [V] | None | n/a | Text, one URL per line [V] | **Every 12 h** (paid tiers every 5 min) [V] | Community ToU applies. Commercial use unclear [?]. | Yes |

---

## 4. Advisories (CERTs and vendors)

| Source | Where | Format / access | Notes |
|---|---|---|---|
| **MyCERT** (CyberSecurity Malaysia) | Advisories at `https://www.mycert.org.my/portal/advisory?id=MA-NNNN.MMYYYY` (e.g. MA-1484.102026) [V] | HTML. RSS existence **unverified** (the site errored when fetched) [?] | Scraping needed. Check the site's terms before reusing advisory text. Store a link plus a short summary. |
| **NACSA / NC4** (Malaysia) | `https://www.nacsa.gov.my/alert.php` (HTML list, newest item 3 Nov 2026) [V]. Detail pages at `https://www.nc4.gov.my/alertAdvisory-detail/NC4-ALR-YYYY-NNNNNN` [V] | HTML only. No RSS or API found [V]. Also posts on Facebook and X. | Scrape politely (once or twice a day). |
| **CISA advisories RSS** | `https://www.cisa.gov/cybersecurity-advisories/all.xml`, `.../alerts.xml`, `.../ics-advisories.xml`, `.../ics-medical-advisories.xml` [K] | RSS 2.0 | See §1: a 2025 plan to retire the feeds was paused. Also has CSAF for ICS advisories at `github.com/cisagov/CSAF` [K]. |
| **Microsoft MSRC CVRF API** | `https://api.msrc.microsoft.com/cvrf/v3.0/updates` (list of monthly docs), `/cvrf/v3.0/cvrf/{YYYY-Mon}`, `/updates('CVE-…')` [V for paths] | JSON or XML (pick via Accept header). No API key needed today [K]. | Updated on Patch Tuesday plus out-of-band. MSRC also publishes **CSAF**: `https://msrc.microsoft.com/csaf/provider-metadata.json` for all Microsoft CVEs, and the CVRF API continues alongside it [V]. Since Oct 2025, also publishes VEX for Azure Linux [V]. |
| **CSAF 2.0 trusted providers** | Find each vendor's `/.well-known/csaf/provider-metadata.json` (e.g. Red Hat, Siemens, Cisco, SUSE, Oracle, CISA) [K]. Aggregator list via `csaf-aggregator` [?]. | JSON. `changes.csv` and ROLIE feeds support incremental polling [K]. | One CSAF parser covers many vendors. |

---

## 5. Standards

| Standard | Version / status | Use in the app | Source |
|---|---|---|---|
| **STIX 2.1** | OASIS Standard (2021) [K] | Internal object model for indicators, malware, threat actors and relationships. PHP has no mature library [?], so map STIX JSON to Eloquent models yourself. | docs.oasis-open.org/cti/stix/v2.1 |
| **TAXII 2.1** | OASIS Standard [V spec page] | Pull feeds from TAXII servers (OTX, MITRE ATT&CK, OpenCTI). Uses HTTPS + JSON with `application/taxii+json;version=2.1`. Optionally expose your own collections. | docs.oasis-open.org/cti/taxii/v2.1 |
| **MITRE ATT&CK** | v20 (13 Oct 2026), data v20.1 [V] | Map IOCs and advisories to techniques. STIX 2.1 bundles in `github.com/mitre-attack/attack-stix-data` [V]. TAXII 2.1 server at `https://attack-taxii.mitre.org/api/v21/` [K]. The old `cti-taxii.mitre.org` was retired [K]. | attack.mitre.org |
| **CAPEC** | v3.9 [K, may be newer] | Attack-pattern lookup. Available as XML and in STIX (`mitre/cti` repo). | capec.mitre.org |
| **CWE** | 4.x (v4.16+ as of 2025) [K, check latest] | Weakness labels on CVEs. Available as XML or CSV downloads. CWE Top 25 is published yearly. | cwe.mitre.org |
| **CVSS 4.0** | FIRST, Nov 2023 [K] | Severity. Store the vector string and compute scores with a PHP library, or use the vendor-provided score. Keep v3.1 for older data. | first.org/cvss/v4-0 |
| **SSVC** | CISA Coordinator tree, Vulnrichment v2.0.3 [V] | Decision points (Exploitation: none/poc/active; Automatable; Technical Impact) shown as badges. | cisa.gov/ssvc |
| **CSAF 2.0 / 2.1** | 2.0 OASIS Standard. 2.1 CS01 on 9 Nov 2026 [V] | Machine-readable vendor advisories and VEX profile. | docs.oasis-open.org/csaf |
| **OpenVEX** | v0.2.0 spec (OpenSSF) [K] | Lightweight VEX statements (not_affected / affected / fixed / under_investigation). | github.com/openvex/spec |
| **TLP 2.0** | FIRST, Aug 2022 [K]. Labels: TLP:RED, TLP:AMBER+STRICT, TLP:AMBER, TLP:GREEN, TLP:CLEAR (replaced WHITE). | Tag every item and enforce access per label. Never show RED/AMBER items on a public dashboard. | first.org/tlp |
| **Sigma** | Spec v2.x. SigmaHQ rules repo is under DRL 1.1 [K] | Link detections to techniques and CVEs. Show rules, don't run them. DRL requires attribution. | github.com/SigmaHQ/sigma |
| **YARA / YARA-X** | YARA 4.5.x. VirusTotal's Rust rewrite YARA-X 1.x is now the recommended engine [K] | Show rule metadata (e.g. from YARAify, a CC0 abuse.ch platform). | virustotal.github.io/yara-x |

---

## 6. Redistribution and terms: what to watch out for

| Restriction | Sources |
|---|---|
| **No commercial use without a paid licence** | abuse.ch URLhaus, ThreatFox, MalwareBazaar (Spamhaus subscription) [V]. VirusTotal public API [V]. Shodan InternetDB (no paid products) [V]. |
| **No derivatives or AI training without consent** | abuse.ch (all platforms, including the clause in §7.3 of its terms) [V] |
| **Rights kept, redistribution not granted** | Spamhaus DROP [V] |
| **Attribution required** | GHSA (CC-BY-4.0) [K]. EPSS (FIRST) [K]. CVE ToU [K]. NVD "not endorsed" notice [K]. SigmaHQ (DRL) [K]. |
| **Freely reusable (CC0 / public domain)** | CISA KEV, Vulnrichment, Feodo Tracker, SSLBL, YARAify [V]. NVD and US Government data [K]. |
| **Free tier too small for a live dashboard** | GreyNoise (10/day unauthenticated, 50/week with account), VirusTotal (500/day), AbuseIPDB blacklist (5/day) [V]. Use these for on-demand enrichment only, with caching. |
| **Check terms before going public** | OTX, PhishTank, OpenPhish, MyCERT/NACSA text [?] |

Suggested safe default for a public or commercial build: NVD, cvelistV5, KEV, EPSS, Vulnrichment, OSV, GHSA, Packagist, Feodo, CISA RSS, MSRC/CSAF, and ATT&CK. Add abuse.ch, VirusTotal and InternetDB only for internal, non-commercial use, or after getting a licence.

---

## 7. Sources consulted (Dec 2026)

- NIST NVD operations update (Apr 2026): https://www.nist.gov/news-events/news/2026/04/nist-updates-nvd-operations-address-record-cve-growth
- abuse.ch "Community First" (Auth-Key): https://abuse.ch/blog/community-first/ and terms: https://abuse.ch/terms-of-use/
- CVE contract extension (Apr 2025): https://therecord.media/cisa-extends-cve-program-contract-with-mitre ; funding renegotiation (Mar 2026): https://threatbeat.com/cve-program-funding-secured-easing-fears-of-repeat-crisis/
- CISA alerts reversal: https://www.infosecurity-magazine.com/news/cisa-reverses-decision-advisory/
- KEV mirror: https://github.com/cisagov/kev-data ; Vulnrichment: https://github.com/cisagov/vulnrichment
- EPSS API: https://api.first.org/epss
- cvelistV5 README (mirror): https://ftp2.gwdg.de/pub/linux/suse/projects/security/csaf-vex/cvelistV5/README.md
- OSV FAQ: https://google.github.io/osv.dev/faq ; GHSA REST: https://docs.github.com/en/rest/security-advisories/global-advisories
- Packagist API: https://packagist.org/apidoc and https://packagist.org/security-advisories
- VirusTotal limits: https://docs.virustotal.com/reference/public-vs-premium-api
- GreyNoise: https://docs.greynoise.io/docs/using-the-greynoise-community-api ; AbuseIPDB: https://docs.abuseipdb.com/
- Shodan InternetDB: https://blog.shodan.io/introducing-the-internetdb-api/
- Spamhaus DROP terms: https://www.spamhaus.org/drop/terms/
- PhishTank: https://PhishTank.com/developer_info.php ; OpenPhish: https://openphish.com/phishing_feeds.html
- MISP feeds: https://www.misp-project.org/feeds ; OpenCTI README: https://github.com/OpenCTI-Platform/opencti
- NACSA alerts: https://www.nacsa.gov.my/alert.php ; MyCERT/NC4 advisory example: https://www.lowyat.net/2026/408157/nacsa-urges-php-systems-patch/
- MSRC CSAF: https://www.microsoft.com/en-us/msrc/blog/2024/11/toward-greater-transparency-publishing-machine-readable-csaf-files
- ATT&CK updates: https://attack.mitre.org/resources/updates/ ; CSAF 2.1: https://docs.oasis-open.org/csaf/csaf/v2.1/csaf-v2.1.html
