# Threat Intelligence Live Updates: full source catalogue (gap-fill)

Research date: 11 Dec 2026. This file **adds to** `feeds-and-standards.md`. It does not repeat what that file covers: NVD, CVE Services/cvelistV5, CISA KEV, EPSS, Vulnrichment, OSV, GHSA, Packagist, FriendsOfPHP, abuse.ch, OTX, MISP, OpenCTI, AbuseIPDB, the GreyNoise Community API, Shodan InternetDB, VirusTotal, Spamhaus DROP, PhishTank, OpenPhish, MyCERT and NACSA/NC4, the CISA RSS feeds, the MSRC CVRF/CSAF API, or the general CSAF provider pattern.

Verification key (same as the colleague's file):
- **[V]**: checked on the provider's own page, or a reliable page, during this session.
- **[K]**: from prior knowledge, not re-checked. Confirm before building on it.
- **[?]**: unverified, unclear, or possibly out of date.

Column shorthand:
- **Access**: RSS, Atom, JSON API, GH (git repo), CSV, XML, TAXII, CSAF, Email (mailing list only), HTML (scrape only).
- **Cost**: Free, Free+key (free account or token needed), Freemium (small free tier), Paid.

---

## 1. Vulnerability databases (beyond NVD/OSV/GHSA/KEV)

| Source | URL / endpoint | Access | Cost | Licence / reuse | Cadence | What it adds |
|---|---|---|---|---|---|---|
| **ENISA EUVD** (EU Vulnerability Database, run under NIS2, launched May 2025 [K]) | API base `https://euvdservices.enisa.europa.eu/api/`. Endpoints: `/vulnerabilities` (filters: vendor, product, assigner, text, fromDate/toDate, fromScore/toScore, fromEpss/toEpss, exploited, page, size), `/lastvulnerabilities`, `/criticalvulnerabilities`, `/exploitedvulnerabilities`, `/enisaid?id=EUVD-…` [V, from a community-written doc]. Official docs at `euvd.enisa.europa.eu/apidoc` were down when fetched [V]. | JSON API, no key for reads [V/?] | Free | No licence was found [?]. EU institutions usually allow reuse with attribution under Commission Decision 2011/833 [K]. Check before republishing. | Continuous | EUVD IDs, EU CSIRT and CNA linkage, ENISA's "exploited" flag (an EU counterpart to KEV), and EPSS shown alongside. Gotchas: score parameters must be integers, otherwise the request returns 403, and the default python-requests User-Agent is blocked [V]. Always send your own UA. |
| **CIRCL Vulnerability-Lookup** (`vulnerability.circl.lu`, also `db.gcve.eu`) | `/api/` (OpenAPI at `/swagger.json`), `/api/cve/{id}`, `/api/last`, `since=` incremental sync, `/api/epss/{id}`, `/api/vex/{id}`. RSS/Atom at `/recent/{source}.rss` (e.g. `all`, `jvndb`, `cnvd`, `fstec`, `certfr_avis`), `/kev-catalogs/feed.atom`, `/sightings/feed.rss`. KEV NDJSON export [V]. | JSON API, RSS, Atom, NDJSON | Free, no auth for reads [V] | Content is TLP:CLEAR, "may be distributed without restriction", subject to the licence of each upstream source [V]. Software is open source and can be self-hosted [V]. | Near real time | **Biggest single gap-filler.** One API that already merges cvelistV5, NVD, FKIE, GHSA, PySec, **JVN iPedia, CNVD, FSTEC BDU**, VARIoT, CERT-FR, Debian, about 16 CSAF vendors, about 21 OSV ecosystems, OpenSSF malicious packages, Vulnrichment and EPSS. Adds **sightings** (exploited / PoC / seen), gathered from Exploit-DB, GitHub, Mastodon, Bluesky and MISP [V]. Its feeds are meant for low volume; use the API for full sync [V]. |
| **JVN / JVN iPedia** (JPCERT/CC + IPA, Japan) | JVN RSS `https://jvn.jp/en/rss/` [V]. iPedia feeds `https://jvndb.jvn.jp/en/feed/` [V]. MyJVN API (getVulnOverviewList, getVulnDetailInfo, getAlertList (Atom/JSON), getStatistics) [V], base `https://jvndb.jvn.jp/myjvn` [K] | RSS (JVNRSS/RDF), XML API | Free | MyJVN API has its own Terms of Use [V, text not read] | Daily | Japanese and Asian vendors that NVD covers thinly. Also JVN-coordinated advisories. |
| **CNNVD / CNVD** (China) | cnnvd.org.cn, cnvd.org.cn | HTML. Bulk XML needs login and manual clicks (CNNVD yearly, CNVD weekly) [V] | Free+account | Unclear [?] | Irregular | Bitsight (Feb 2026) [V]: CNNVD mirrors almost all CVEs and publishes 84% within a week. CNVD manages only 27%. About 0.2–0.6% of entries appear before the CVE. Data quality is poor: typos in CVE IDs, default dates, mismatched records, missing severity, and no changelog. Recorded Future says the MSS influences what gets published [V, headline]. **Use only through CIRCL's `cnvd` feed, as a low-credibility signal.** |
| **BDU FSTEC** (Russia) | bdu.fstec.ru. XML/XLSX full export [K] | XML, XLSX download | Free | Unclear. Geo-blocking and sanctions/compliance questions apply [?] | Irregular | Russian domestic software. Ingest it through CIRCL's `fstec` source [V] rather than directly. |
| **VulnCheck Community** (KEV, NVD++/"NVD-2 replacement", XDB exploit index) | `https://api.vulncheck.com/v3/index/vulncheck-kev` etc. [K]; vulncheck.com/kev [V] | JSON API, bulk backup files [K] | Free+key | **VulnCheck KEV is free for open-source and commercial use, including as a service, provided you prominently attribute "VulnCheck KEV"** [V]. Other indexes have their own terms [?] | Continuous. Community rate limit is 1,000 req/min since Feb 2026 [V] | A much larger KEV, with exploitation evidence links, often ahead of CISA. XDB lists exploit/PoC repos. NVD++ backfills CPEs. |
| **Vulners** | vulners.com, `/api/v3/search/id/`, `/search/lucene` [V] | JSON API | Freemium | Free accounts get the portal plus ID lookup without spending credits. Bulk collections and premium data via API are **commercial/trial only** [V]. EULA applies [V, not read]. | Continuous | 200+ source aggregator (vendor bulletins, exploits, GitHub PoCs). Good for on-demand lookups, not bulk feeds. |
| **VulDB** | vuldb.com. RSS `vuldb.com/?rss.recent` [K]; API `vuldb.com/?api` [K] | RSS, JSON API | Freemium. 50 API credits/day for free accounts, dropping to 5 [V] | Site footer says **CC BY-NC-SA** [V]. Treat as non-commercial. | Continuous | Fast, and it is also a CNA that assigns many CVEs to small PHP projects. |
| **Snyk Vulnerability DB** | security.snyk.io | HTML. API only for paid orgs [K] | Paid for API | No redistribution [K] | Continuous | Good package coverage. Link to it, don't ingest. |
| **OpenCVE** | app.opencve.io (SaaS, free tier with API) [K]; self-host from github.com/opencve/opencve [K] | JSON API, email/webhook alerts | Freemium / self-host | Software licence: check it, may be BSL or AGPL [?] | Mirrors cvelistV5 | Vendor/product subscriptions and change tracking. Useful as a reference design. |
| **Wiz Vulnerability Database** | wiz.io/vulnerability-database [K] | HTML [?] | Free to read | Proprietary [?] | ? | Cloud-focused context. Link only. |
| **Debian Security Tracker** | `https://security-tracker.debian.org/tracker/data/json` [K]; DSA/DLA RSS [K]; OVAL [K] | JSON, RSS, OVAL | Free | Debian data, free to reuse [K] | Several times a day | Per-package fix status for PHP and its extensions. Shows which distros are really affected. |
| **Ubuntu** | `https://ubuntu.com/security/cves.json`, `/notices.json` [K]; OVAL; OSV export [K] | JSON API, OVAL, OSV | Free | Canonical terms, generally reusable [?] | Daily | USN notices with priority ratings. |
| **Red Hat** | Security Data API `https://access.redhat.com/hydra/rest/securitydata/cve.json` [K]; CSAF/VEX `https://security.access.redhat.com/data/csaf/v2/` [K] | JSON, CSAF 2.0, VEX | Free | CC BY 4.0 [K] | Daily | Independent severity ratings and VEX "not affected" statements. |
| **Wordfence Intelligence** (WordPress) | Vulnerability Data Feed API v3 (production and scanner feeds) [K]; docs pages returned empty when fetched [V] | JSON API, free key (needed since v2/v3) [K] | Free+key | Launched in 2022 as a "free vulnerability database for commercial use" [V, page title]. Attribution required [K]. Re-check the T&C, which didn't load. | Daily or faster | The best free source for WP plugins and themes. Wordfence is also a CNA. |
| **WPScan** (Automattic) | wpscan.com/api | JSON API | Free Researcher plan: **25 calls/day, non-commercial only** [V]. Enterprise: quote | Commercial use needs a paid licence [V] | Continuous | Data on WP plugins and themes. Too limited for a public app on the free plan. |
| **Patchstack** | patchstack.com/database (HTML); Threat Intelligence API [V] | JSON API | Paid (custom pricing) for the TI API [V] | Proprietary | Continuous | Covers WordPress, Drupal, Joomla and Laravel packages. Patchstack is a big CNA, so its CVEs reach cvelistV5 anyway. |
| **CISA ICS advisories (CSAF)** | `github.com/cisagov/CSAF` [K] (RSS already covered in the colleague's file) | CSAF JSON on GitHub | Free | US Gov, public domain [K] | When CISA publishes | Machine-readable ICS/OT products and versions. Only the CSAF part is new here. |
| **CERT/CC Vulnerability Notes / VINCE** | kb.cert.org/vuls; JSON API under `kb.cert.org/vuls/api/` [K]; VINCE portal for coordination | JSON API [K], HTML | Free | Carnegie Mellon terms [?] | Ad hoc | Multi-vendor coordinated disclosures (e.g. protocol bugs). Few items, but high signal. |
| **Linux kernel CNA** | `linux-cve-announce` list (lore.kernel.org has Atom) [K]; git `git.kernel.org/pub/scm/linux/security/vulns.git` (JSON/mbox per CVE) [K] | Atom, GH-style git | Free | GPL / kernel terms [K] | Many per day | Very high volume, mostly low-severity. **Filter it**, or it will flood the feed. |
| **PHP ecosystem extras** | php.net news/releases RSS [K]; Drupal SA RSS `drupal.org/security/rss.xml` [K]; Joomla VEL [K] | RSS | Free | Project terms | Ad hoc | Relevant to the app's own PHP/Laravel stack. Drupal is also aggregated by CIRCL [V]. |

> cvelistV5 delta handling is covered in the colleague's file. Nothing new here beyond that.

---

## 2. Exploit, PoC and weaponisation signals

| Source | URL / access | Cost | Licence | Cadence | Signal value / caveats |
|---|---|---|---|---|---|
| **Exploit-DB** (OffSec) | `gitlab.com/exploit-database/exploitdb`, `files_exploits.csv` (includes a CVE column) [K/partly V]; RSS `exploit-db.com/rss.xml` [K] | Free | Repo is GPLv2 [K]. Exploit code belongs to its authors. | Several times a week | A curated public exploit. Strong "weaponised" signal. Store metadata only. |
| **Metasploit modules** | `github.com/rapid7/metasploit-framework`, `db/modules_metadata_base.json` (contains CVE references) [K] | Free | BSD-3 [K] | Weekly releases | A module existing means mass exploitation is easy. Very strong signal. |
| **Rapid7 AttackerKB** | attackerkb.com API (free key) [K] | Free+key | Rapid7 terms [?] | Continuous | Community ratings of attacker value and exploitability. Gap: not in the brief, but useful. |
| **ProjectDiscovery Nuclei templates** | `github.com/projectdiscovery/nuclei-templates`; `cves.json` index [K] | Free | MIT [K] | Daily | A template means the bug can be scanned for at internet scale. Strong signal for web/PHP CVEs. |
| **nomi-sec/PoC-in-GitHub** | GitHub repo, one JSON file per CVE listing PoC repos [V exists] | Free | Repo licence unclear [?] | Several times a day [K] | Early PoC signal. **Many "PoCs" are fake or malware**: never link people to them without a warning, and never run them. |
| **trickest/cve** | GitHub repo, one Markdown file per CVE with PoC links [V exists] | Free | Unclear [?] | Daily [K] | Same as above. Markdown needs parsing. |
| **Packet Storm** | packetstormsecurity.com RSS [K]. The site went offline in 2025 and later returned in a different form [?] | Free | Proprietary | ? | Historic exploit and advisory archive. **Check its status first.** |
| **ZDI (Trend Micro)** | RSS `https://www.zerodayinitiative.com/rss/published/` and `/rss/upcoming/` [V] | Free | Proprietary. Headlines and links are fine. | Daily | "Upcoming" lists bugs reported to vendors but not yet patched (vendor + CVSS). This is a leading indicator. Pwn2Own results also appear here. |
| **inthewild.io** | inthewild.io, API `/api/exploited` [?] | Free | ? | ? | Community-reported exploitation with sources. **Possibly unmaintained** [?]. |
| **Shadowserver** | dashboard.shadowserver.org (public statistics); network reports, free for network owners and CERTs; REST API with a key on request [V] | Free (vetted) | Dashboard terms not checked [?]. Reports are need-to-know [V]. | Daily | Counts of exposed and vulnerable instances by country (e.g. "N unpatched Fortinet devices in MY"). Show aggregates only. |
| **GreyNoise tags / trends** | viz.greynoise.io tags and trends pages; GreyNoise blog/RSS [K]. Community API is in the colleague's file. | Free (web), API paid | Proprietary | Live | "Mass scanning started for CVE-X" is a strong signal. On the free tier, use the blog and tag pages only. |
| **CISA KEV additions** | Already covered. Diff `catalogVersion` to raise "new KEV" events. | — | CC0 | — | — |
| **Google Project Zero "0day In-the-Wild"** | projectzero.google/0day.html links a Google Sheet [V]. Export it as CSV [K]. | Free | Google terms [?] | Ad hoc | An authoritative list of exploited 0-days. Low volume, top credibility. Pair it with GTIG's yearly zero-day review [V]. |

---

## 3. Vendor PSIRTs and patch cycles

| Vendor | Feed / API | Access | Cadence | Notes |
|---|---|---|---|---|
| **Microsoft MSRC** | Security Update Guide RSS `https://api.msrc.microsoft.com/update-guide/rss` [K]. RSS added Oct 2022 [V]. | RSS (+ CVRF/CSAF, already covered) | **Patch Tuesday**: 2nd Tuesday, plus out-of-band | The RSS gives per-CVE change events cheaply. |
| **Cisco PSIRT openVuln** | `https://apix.cisco.com/security/advisories/v2/...` [V]. OAuth2 client credentials from Cisco API Console [K]. Limits **5/s, 30/min, 5,000/day** [V]. RSS `sec.cloudapps.cisco.com/security/center/psirtrss20/CiscoSecurityAdvisory.xml` [K]. CSAF provider [K]. | JSON API, RSS, CSAF | Ad hoc, plus bundled publications | Free Cisco account. |
| **Fortinet PSIRT** | `https://filestore.fortinet.com/fortiguard/rss/ir.xml` [V]; Outbreak Alerts `…/outbreakalert.xml`; Threat Signal `…/threatsignal.xml` [V] | RSS | Monthly on the 2nd Tuesday [K], plus emergency advisories | Fortinet bugs often go straight into KEV. High priority. |
| **Palo Alto Networks** | `security.paloaltonetworks.com/rss.xml`; JSON `security.paloaltonetworks.com/json/` [K]; CSAF [K] | RSS, JSON, CSAF | Monthly (2nd Wednesday) plus ad hoc [K] | |
| **Ivanti** | Security advisories on forums.ivanti.com / ivanti.com/blog [K] | HTML, blog RSS [?] | Monthly, on Patch Tuesday [K] | Frequent KEV entries. Probably needs scraping. |
| **Citrix / NetScaler** (Cloud Software Group) | support.citrix.com security bulletins [K] | HTML, email alerts [?] | Ad hoc | Scrape, or rely on CISA/KEV and news. |
| **VMware by Broadcom** | VMSA list on support.broadcom.com [K] | HTML, email [?]. The old VMware RSS was lost in the migration [?] | Ad hoc | Fallback: CIRCL or CSAF if Broadcom publishes it [?]. |
| **Oracle CPU** | oracle.com/security-alerts. RSS `oracle.com/ocom/groups/public/@otn/documents/webcontent/rss-otn-sec.xml` [K] | RSS, HTML | **Quarterly**: 3rd Tuesday of Jan, Apr, Jul, Oct [K] | Large risk matrices. Link to them, don't parse. |
| **SAP** | SAP Security Patch Day page (public summary). Notes need an S-user login [K] | HTML | Monthly, 2nd Tuesday [K] | Store the summary only. |
| **Apple** | support.apple.com/en-us/100100 (security releases) [K]; `security-announce` mailing list [K] | HTML, Email | Ad hoc | Apple marks some fixes "may have been exploited", which counts as an ITW signal. |
| **Google Chrome** | Chrome Releases blog Atom `chromereleases.googleblog.com/feeds/posts/default` [K] | Atom | Weekly | "Exploit for CVE-X exists in the wild" wording is a 0-day flag. |
| **Android** | source.android.com/docs/security/bulletin [K] | HTML | Monthly. Moved to a risk-based model in 2025, with some months shipping no patches [?] | Pixel bulletin is separate. |
| **Adobe** | helpx.adobe.com/security.html (APSB bulletins) [K] | HTML, RSS [?] | Patch Tuesday | |
| **Atlassian** | Monthly security bulletin plus critical advisories on confluence.atlassian.com [K] | HTML, RSS [?] | Monthly (3rd Tuesday) [K] | Confluence bugs are often in KEV. |
| **Linux kernel CNA** | See §1 | Atom, git | Daily | Volume warning. |
| **Generic** | Many of the above publish CSAF (`/.well-known/csaf/`). Use the CSAF path from the colleague's file first, then RSS, then HTML. | | | Patch-calendar widget: MS/Adobe/SAP/Fortinet/Ivanti on the 2nd Tuesday, Oracle quarterly, Atlassian on the 3rd Tuesday [K]. |

---

## 4. Threat research blogs (RSS)

All of these are **free RSS, proprietary content**. Store the title, link, date and a short summary of 1–2 sentences in your own words. Don't copy full text. All URLs below are **[K]**: confirm each with a fetch while building.

| Source | Feed URL (confirm) | Region / focus |
|---|---|---|
| Google Threat Intelligence Group (Mandiant) | cloud.google.com/blog/topics/threat-intelligence (find the RSS link on the page) [?] | APT, 0-day, global |
| Microsoft Threat Intelligence | microsoft.com/en-us/security/blog/topic/threat-intelligence/feed/ | Nation-state, Storm-#### naming |
| Cisco Talos | blog.talosintelligence.com/rss/ | Malware, vulnerability research |
| Palo Alto Unit 42 | unit42.paloaltonetworks.com/feed/ | APT, cloud |
| CrowdStrike | crowdstrike.com/blog/feed/ [?] | eCrime and APT naming |
| Kaspersky Securelist | securelist.com/feed/ | APT, Asia/Russia visibility. Some governments restrict Kaspersky use [K]. |
| ESET WeLiveSecurity | welivesecurity.com/en/rss/feed/ | Malware, APT |
| Sophos X-Ops | news.sophos.com/en-us/category/threat-research/feed/ | Ransomware incident response |
| Check Point Research | research.checkpoint.com/feed/ | Weekly threat intel |
| Recorded Future Insikt / The Record | recordedfuture.com/research (RSS?) [?]; therecord.media/feed/ | Research and news |
| Proofpoint Threat Insight | proofpoint.com/us/blog/threat-insight (RSS?) [?] | Email threats, TA-#### naming |
| SentinelLabs | sentinelone.com/labs/feed/ | APT, macOS |
| Trend Micro Research | trendmicro.com/en_us/research.html (RSS?) [?] | Asia-Pacific visibility |
| The DFIR Report | thedfirreport.com/feed/ | Full intrusion timelines with IOCs (some IOCs are paid) |
| Huntress | huntress.com/blog (RSS?) [?] | SMB, ITW exploitation notices |
| Rapid7 | rapid7.com/blog/rss/ [?] | ETR ("emergent threat response") posts on ITW exploitation |
| Volexity | volexity.com/blog/feed/ | Edge-device 0-days |
| Elastic Security Labs (extra) | elastic.co/security-labs/rss/feed.xml [?] | Malware analysis |
| **Asia-Pacific** | | |
| Group-IB | group-ib.com/blog (RSS?) [?] | APAC eCrime, Singapore HQ until 2023 [K] |
| JPCERT/CC | `jpcert.or.jp/english/rss/jpcert-en.rdf`; blog `blogs.jpcert.or.jp/en/atom.xml` [K] | Japan alerts and malware analysis |
| HKCERT | hkcert.org RSS (security bulletins) [K] | Hong Kong |
| KrCERT/KISA | boho.or.kr / knvd.krcert.or.kr [K] | Korean, mostly HTML [?] |
| ACSC (Australia) | cyber.gov.au feeds exist (listed on feed directories) [V]. Exact URL not checked [?]. | Alerts and advisories |
| Singapore CSA / SingCERT | csa.gov.sg/alerts-and-advisories/alerts and /advisories: **no RSS on the page** [V]. HTML list with `al-YYYY-NNN` and `ad-YYYY-NNN` slugs [V]. | Scrape |
| CyberSecurity Malaysia / MyCERT | Covered in colleague's file | |

---

## 5. News and aggregators

| Source | Access | Cost / terms | Notes |
|---|---|---|---|
| BleepingComputer | RSS `bleepingcomputer.com/feed/` [K] | Free. Headlines and links only. | Fastest on ransomware and breaches |
| **Cyber Security News** (cybersecuritynews.com; co-founder and editor-in-chief Gurubaran KS, sister site of GBHackers) | RSS `cybersecuritynews.com/feed/`, mirrored at `feeds.feedburner.com/cyber-security-news` [V, via site footer]. Sections: Threats, Cyber Attacks, Vulnerabilities, Breaches. Also on Telegram, LinkedIn and X. Sandbox proxy blocked direct fetch. | Free. © all rights reserved; no published reuse terms found [V]. Store headlines and links only. | High volume, fast write-ups of new CVEs, PoCs and campaigns, often rewriting vendor research. Grade C3: follow it to the original source before alerting. GBHackers feed: `feeds.feedburner.com/gbhackers` [V, via allinfosecnews list]. |
| The Hacker News | RSS `feeds.feedburner.com/TheHackersNews` [K] | Free | High volume, some sponsored posts. Rate source credibility as C. |
| SecurityWeek | RSS `securityweek.com/feed/` [K] | Free | Good ICS and patch coverage |
| Dark Reading | RSS `darkreading.com/rss.xml` [K] | Free | |
| The Record (Recorded Future News) | RSS `therecord.media/feed/` [K] | Free | Policy and government |
| Krebs on Security | RSS `krebsonsecurity.com/feed/` [K] | Free | Low volume, high-quality investigations |
| **SANS ISC** | Diaries RSS `isc.sans.edu/rssfeed_full.xml` [K]; **API `isc.sans.edu/api/`** (e.g. `infocon`, `topports`, `topips`, `threatfeeds`, add `?json`) [K/V] | Free. Rules: ≤1 req/s, put a contact email in the UA, use the API not scraping, credit "SANS Internet Storm Center" with a link [V]. Content licence may be CC BY-NC-SA [?]. | Daily handler diaries, DShield honeypot data, InfoCon level (a nice header widget) |
| SC Media | RSS (check scworld.com) [?] | Free | |
| CyberScoop | RSS `cyberscoop.com/feed/` [K] | Free | US government |
| Risky Business / Risky Bulletin | risky.biz podcast RSS; Risky Bulletin newsletter feed [?] | Free | Weekly digest |
| Extras: Help Net Security, SecurityAffairs, Infosecurity Magazine, The Register (security) | RSS [K] | Free | |
| **Feedly Threat Intelligence** | Feedly API (Enterprise) [K]; public CVE pages `feedly.com/cve/...` [V exists] | Paid for TI and API | Good AI-tagged CVE/actor feeds. Later. |
| Inoreader | API on paid plans [K] | Paid for API | A reader, not a source. Skip for the MVP. |
| Talkback (talkback.sh) | Web; RSS/API? [?] | Free [?] | Curated infosec aggregator |
| cvefeed.io | Web, RSS [?] | Freemium [?] | CVE news aggregator |
| General news APIs (NewsAPI.org, GDELT) | JSON API | NewsAPI dev tier is non-commercial with delayed results [K]. GDELT is free [K]. | Use only for broad "cyber" keyword monitoring |

---

## 6. Ransomware leak-site tracking and breach data

| Source | Access | Cost | Licence / terms | Notes |
|---|---|---|---|---|
| **ransomware.live** | Legacy `https://api.ransomware.live/v2` (`/recentvictims`, `/groups`, `/countryvictims/MY`, `/sectorvictims/...`, `/yara/<group>`) is kept for compatibility only. New: `api-pro.ransomware.live` with a free personal token, and a **TAXII 2.1/STIX 2.1** collection [V] | Free+token | **Non-commercial only without written approval. Must attribute and link. Don't republish raw data, re-serve it as a feed or API, or poll faster than every 30 min (cache TTL)** [V] | Best coverage. Fine for an internal or non-commercial MVP. |
| **RansomLook** (CIRCL's Alexandre Dulaunoy et al.) | ransomlook.io: Swagger API at `/doc/`, RSS `ransomlook.io/rss.xml`; self-hostable [V] | Free | **Data is CC BY 4.0, commercial use OK with credit. Software is AGPL-3.0** [V] | **The reuse-friendly choice. Tier 1.** |
| ransomwatch (joshhighet) | GitHub `posts.json`, `groups.json` | Free | Unlicense [V, via ecosyste.ms] | Reportedly still pushed [V, stale-cache source]. Possibly unmaintained [?]. Check the last commit. |
| ecrime.ch | Web dashboard, API v1 with login [V via Cyware doc] | Paid, maybe with a community tier [?] | Proprietary | Commercial-grade alternative |
| DeXpose | dexpose.io (free ransomware/leak tracker) [?] | Free [?] | ? | Not verified |
| RansomFeed (ransomfeed.it) | RSS [?] | Free [?] | ? | Italian-run aggregator |
| **Have I Been Pwned** | `/api/v3/breaches`, `/breach/{name}`, `/latestbreach`, `/dataclasses` **need no key** [V]. Domain and email search need the `hibp-api-key` header [V]. | Breach catalogue is free. Domain search is free only for domains with ≤10 breached addresses, then Core from $4.39/mo. **Core plans may not search third-party domains; that needs Pro, from $379/mo** [V] | **Breach/paste data is CC BY 4.0: credit HIBP with a link.** Pwned Passwords has no licence requirement. Send an accurate UA, or requests get 403 [V]. | Show a "new breach added" feed from `/latestbreach`. |
| DataBreaches.net | RSS `databreaches.net/feed/` [K] | Free | Proprietary | Investigative breach reporting |
| Breach portals (extra) | US HHS OCR breach portal, state AG lists (CSV/HTML) [K] | Free | Public records | Healthcare and US breach notices |

---

## 7. Government and regulatory

| Body | Feed / URL | Access | Notes |
|---|---|---|---|
| CISA | Already covered (RSS, KEV, ICS CSAF) | | |
| **NCSC UK** | `ncsc.gov.uk/api/1/services/v1/all-rss-feed.xml`; also `news-`, `guidance-`, `blog-post-`, `report-rss-feed.xml` (weekly threat reports) [V] | RSS | Open Government Licence v3 is likely [K] |
| ENISA | enisa.europa.eu news RSS [?]; EUVD (see §1) | RSS?, API | Threat Landscape report each year |
| **CERT-EU** | `cert.europa.eu/publications/security-advisories-rss`, `/threat-intelligence-rss`, `/security-guidance-rss` [V] | RSS | Advisories that pull together multi-vendor patches. Good quality. |
| **CERT-FR (ANSSI)** | `cert.ssi.gouv.fr/feed/`, `/avis/feed/`, `/alerte/feed/`, `/cti/feed/` [K]. Also aggregated by CIRCL as `certfr_avis` / `certfr_alerte` [V] | RSS, JSON per item [K] | Etalab Open Licence 2.0 (commercial reuse with attribution) [K]. Reuse-friendly. |
| **BSI / CERT-Bund** | WID portal `wid.cert-bund.de` (RSS, CSAF provider) [K] | RSS, CSAF | German text. CSAF is aggregated by CIRCL [V]. |
| Canadian Centre for Cyber Security (extra) | `cyber.gc.ca/api/cccs/rss/v1/get?feed=alerts_advisories&lang=en` [K] | RSS | Daily roll-ups of vendor patches. Very useful. |
| ACSC (Australia) | cyber.gov.au alerts and advisories, RSS exists [V], URL not checked [?] | RSS | |
| Singapore CSA | HTML only [V] | HTML | Scrape `al-` and `ad-` items |
| Malaysia NACSA/NC4/MyCERT | Covered in colleague's file | | |
| FBI IC3 | ic3.gov/PSA (PSAs and joint advisories) [K]; RSS? [?] | HTML, RSS? | Joint CSAs also appear on CISA's feed |
| FS-ISAC, H-ISAC, other ISACs | Members-only portals, TAXII for members [K] | TAXII (members) | **Paid membership, TLP-bound, no redistribution.** Not for a public app. |
| APCERT | apcert.org: annual reports, drill news [K] | HTML/PDF | Directory of APAC CERTs. Low cadence. |
| Others worth adding | NCSC-NL (advisories, CSAF) [K], CERT.at [K], NCSC NZ [K], JPCERT (§4), HKCERT (§4) | RSS/CSAF | |

---

## 8. Social and community signals

| Source | Access | Cost / terms | Notes |
|---|---|---|---|
| **Mastodon (infosec.exchange etc.)** | Public REST `/api/v1/timelines/tag/{hashtag}` (no auth on most instances), streaming API [K] | Free. Respect each instance's ToS and rate limits (about 300 req/5 min default [K]) | Many researchers moved here from X. Track #CVE, #infosec, #threatintel. |
| **Bluesky** | Jetstream WebSocket `wss://jetstream.us-east.bsky.network` / `us-west`: **live stream needs no auth and Bluesky has "no plans" to add any; replay/archive needs a token** [V]. Feed generators also available. | Free | Filter the firehose for CVE-ID regexes. PHP needs a long-running worker (e.g. ReactPHP/Ratchet). |
| Reddit (r/netsec, r/cybersecurity) | Data API, OAuth | Free tier about 100 queries/min, **non-commercial**. Commercial use needs an agreement; one third-party report cites $12k/mo [V, vendor-biased source]. Responsible Builder pre-approval for new apps [?] | Public `.rss` endpoints on subreddits exist [K], but are subject to the same terms [?]. |
| X / Twitter | API v2 | **Pay-per-use: $0.005 per post read, capped at 3M reads/month, Enterprise above that** [V] | Expensive at scale. Tier 3. |
| Telegram | Bot API only sees channels where the bot is an admin. Reading public channels needs an MTProto user client (e.g. MadelineProto in PHP) [K] | Free, but ToS and account-ban risk [K] | Hacktivist and leak channels. Legal and ethical review needed. Tier 3. |
| **cvemon (Intruder)**, successor to cvetrends | `cvemon.intruder.io/trending`; **RSS `cvemon.intruder.io/rss/cvetrends/latest`, updated hourly** [V] | Free. Terms not stated [?] | Social "hype score" per CVE. Easy Tier 2 add. |
| Mondoo CVE Trends | mondoo.com/vulnerability-intelligence/cve-trends: news + Mastodon + Bluesky [V] | Web only. No API or RSS seen [V] | Link out |
| SOCRadar CVE Radar trends | socradar.io/free-tools/cve-radar/trends [V exists] | Free web [?] | Link out |
| CVEcrowd, CVEShield, SecurityVulnerability.io | Web [?] | ? | Not verified this session |
| CIRCL sightings | `/sightings/feed.rss` (§1) [V] | Free | Social and exploit sightings already normalised. **The best free machine-readable option.** |

---

## 9. Malware, phishing and IOC extras

| Source | Access | Cost | Licence | Notes |
|---|---|---|---|---|
| Hybrid Analysis (CrowdStrike) | REST API v2 with a free key; `/feed/latest` [K] | Free+key (some endpoints need vetting) [K] | Non-commercial for the free tier [?] | Sandbox reports, recent malicious samples |
| ANY.RUN | Public submissions page (HTML). TI Lookup and Feeds are paid [K] | Freemium | Proprietary | Link only |
| Triage (tria.ge, Recorded Future) | API with a free researcher account [K] | Free+key | Terms [?] | Malware family configs and C2 extraction |
| **CIRCL hashlookup** | `hashlookup.circl.lu` REST, bulk [K] | Free | CC BY [K] | Known-good file lookup (cuts false positives) |
| CIRCL passive DNS/SSL | Vetted access only [K] | Free (vetted) | TLP | Not for a public app |
| Botvrij.eu | MISP feed, CSV/TXT [K] | Free | Free reuse, TLP:CLEAR [K] | Small, curated |
| blocklist.de | `lists.blocklist.de/lists/all.txt` and per-service lists [K] | Free | Fair use [K] | Attacking IPs (SSH, mail, web) |
| Emerging Threats Open | `rules.emergingthreats.net/open/`, `blockrules/compromised-ips.txt` [K] | Free | Mixed BSD/GPL rules [K] | New rule names mention CVEs, so a rule release is a "detection available" signal |
| montysecurity/C2-Tracker | GitHub: lists of C2 IPs by framework (Cobalt Strike, Sliver, etc.) from Shodan/Censys queries [K] | Free | Licence [?] | Updated about weekly [K] |
| CERT Polska warning list | `hole.cert.pl/domains/domains.txt` (also JSON/CSV) [K] | Free | Reuse allowed [?] | Phishing domains targeting Poland. High quality. |
| PhishStats | phishstats.info API/CSV [K] | Free | ? | Uptime uncertain [?] |
| crt.sh | `crt.sh/?q=%25.example.com&output=json` [K] | Free | No SLA. Often overloaded [K]. | Lookalike-domain detection for watched brands |
| CertStream | Self-host `certstream-server-go` [K]. The public Calidog server has been unreliable [?]. | Free | MIT [K] | Real-time CT log stream for phishing domains |
| Newly registered domains | WhoisDS free daily list (delayed) [K]; dnstwist (self-run) [K] | Free | Terms [?] | Typosquat watch |
| IPsum (stamparm) / FireHOL | GitHub daily aggregated IP blocklists [K] | Free | Unlicense / per list [K] | Cheap IP reputation |
| OpenSSF malicious packages | GitHub, OSV format. Aggregated by CIRCL [V] | Free | Apache-2.0 [K] | Malicious Packagist/npm packages: relevant to the PHP supply chain |

---

## 10. Commercial and aggregated TI platforms (for later)

| Platform | Free tier | Notes |
|---|---|---|
| Recorded Future | No free API. Free browser extension; The Record is free [K] | Enterprise pricing |
| Google Threat Intelligence / VirusTotal | VT public API is in the colleague's file. GTI is paid [K]. | Mandiant Advantage Free was folded into GTI [?] |
| Flashpoint (incl. VulnDB) | No free API [K] | Strong vulnerability data that isn't in CVE. Paid. |
| Intel 471 | Paid. Free blog [K] | Underground and eCrime |
| CrowdSec CTI API | Free community key with a small daily quota [?]. Free community blocklists [K]. | IP reputation from the crowd network |
| Pulsedive | Free API with monthly limits [?], non-commercial [?] | IOC enrichment and feeds |
| ThreatBook | Free CTI API quota [?] | Strong China/APAC visibility |
| Censys | Free account with limited searches [?] | Exposure data, an alternative to Shodan |
| URLScan.io | Free API key: public scans and search with daily quotas [?] | Phishing page screenshots, newly seen phishing kits |
| IBM X-Force Exchange (extra) | Free API with a monthly quota [?] | General enrichment |
| SOCRadar free tools (extra) | Web [V exists] | CVE Radar, ransomware tracker |

---

## 11. Recommended tiers for the MVP (in addition to the colleague's safe default set)

**Tier 1: must-have, free, machine-readable, reuse-friendly**
1. **CIRCL Vulnerability-Lookup** (API + RSS + sightings + KEV catalogs). One integration that covers JVN, CNVD, BDU, CERT-FR, CSAF vendors and Debian.
2. **ENISA EUVD API** (EU exploited flag, EUVD IDs).
3. **VulnCheck KEV** (free key; must attribute "VulnCheck KEV").
4. **Red Hat / Debian / Ubuntu** JSON or CSAF (fix status).
5. **Exploit/PoC metadata**: Exploit-DB CSV (GPL), Metasploit metadata (BSD), Nuclei templates (MIT).
6. **ZDI published and upcoming RSS**.
7. **Vendor PSIRT feeds**: MSRC RSS, Cisco openVuln, Fortinet `ir.xml`, Palo Alto RSS/JSON, Chrome Releases, Oracle CPU RSS.
8. **Government RSS**: NCSC UK, CERT-EU, CERT-FR (Etalab), Canadian Cyber Centre, JPCERT, plus the colleague's CISA and Malaysia sources.
9. **RansomLook** (CC BY 4.0) for ransomware victims.
10. **HIBP breach catalogue** (no key, CC BY 4.0).
11. **Wordfence Intelligence feed** (free, commercial OK [K]). Re-verify the T&C first.

**Tier 2: valuable, with caveats (attribution, non-commercial, noise or effort)**
- Research-blog and news RSS, as headline + link + own-words summary only.
- SANS ISC API (rate rules; possible NC licence).
- PoC-in-GitHub and trickest/cve (malware risk, label it "unverified PoC").
- cvemon trending RSS, Bluesky Jetstream, Mastodon hashtags.
- AttackerKB, Project Zero 0-day sheet, Shadowserver dashboard aggregates.
- ransomware.live (**non-commercial**, 30-min polling), VulDB (NC, few credits).
- Linux kernel CNA (filtered), Drupal/PHP RSS.
- HTML scrapers: Singapore CSA, Ivanti, Citrix, Broadcom VMSA, SAP, Apple.

**Tier 3: later, paid, or high risk**
- Reddit, X, Telegram.
- CNNVD/CNVD/BDU directly (use CIRCL instead).
- Snyk, Patchstack TI API, WPScan Enterprise, Vulners commercial.
- HIBP domain search for third parties (Pro).
- ISAC feeds, ecrime.ch, Feedly TI, Recorded Future, GTI, Flashpoint, Intel 471, Censys, ANY.RUN.

---

## 12. Licence pitfalls (new ones; see colleague §6 for abuse.ch, VT, InternetDB, Spamhaus)

| Pitfall | Sources |
|---|---|
| **Non-commercial only** | ransomware.live [V], WPScan free [V], VulDB (CC BY-NC-SA footer) [V], Reddit free tier [V-ish], SANS ISC content [?], Hybrid Analysis/Pulsedive free tiers [?], NewsAPI dev [K] |
| **No redistribution or re-serving as a feed** | ransomware.live (no raw data, no relaying user queries) [V], Vulners bulk (commercial only) [V], Snyk [K], ISACs (TLP) [K], Shadowserver reports (need-to-know) [V] |
| **Mandatory attribution** | VulnCheck KEV (prominent) [V], HIBP (CC BY + link) [V], RansomLook (CC BY) [V], SANS ISC (credit + link) [V], CERT-FR (Etalab) [K], Red Hat (CC BY) [K], ransomware.live [V] |
| **Copyleft affects only the code you ship** | Exploit-DB repo GPLv2, RansomLook software AGPL. Data use is fine, but don't bundle their code. |
| **Scraping limits** | SANS ISC (1 req/s, UA with email) [V]. HTML-only government sites: check robots.txt and terms, poll at most a few times a day. EUVD blocks default library UAs [V]. Packagist UA rules are in the colleague's file. |
| **Copyrighted text** | All news and vendor blogs: store the headline, link and an own-words summary. Never full-text, and don't use it as AI-training data without permission. |
| **Paid per call** | X ($0.005/read) [V], HIBP domain search beyond 10 addresses [V] |
| **Jurisdiction and sanctions** | BDU (Russia), CNNVD/CNVD (China): data-quality issues and possible compliance concerns. Kaspersky content is restricted in some government contexts [K]. |
| **Unsafe content** | GitHub PoC aggregators can link to malware. Never auto-fetch or execute, and label them clearly. |

---

## 13. Reliability and credibility rating (Admiralty / NATO system)

Give every item two letters: **source reliability (A–F)** for the publisher, and **information credibility (1–6)** for the claim. Show them as a badge (e.g. `B2`).

| Reliability | Meaning | Default source assignment |
|---|---|---|
| A: Completely reliable | Authoritative owner of the fact | Affected vendor PSIRT, CISA KEV, CNA record, national CERT advisory |
| B: Usually reliable | Established, accountable, rarely wrong | GTIG/Mandiant, MSTIC, Talos, Unit 42, ESET, Kaspersky, Project Zero, VulnCheck, ZDI, CERT-EU, CIRCL |
| C: Fairly reliable | Reputable but secondary or speed-focused | BleepingComputer, SecurityWeek, The Record, THN, SANS ISC diaries |
| D: Not usually reliable | Unvetted or crowd-sourced | Social posts, PoC-in-GitHub entries, leak-site claims (ransomware.live/RansomLook mirror the criminals' claims) |
| E: Unreliable | Known poor quality | CNNVD/CNVD data quality (per Bitsight) [V], content farms |
| F: Cannot be judged | New or unknown source | Default for any newly added feed |

| Credibility | Rule the app can apply automatically |
|---|---|
| 1: Confirmed | Confirmed by an A source (vendor advisory or KEV), **or** by 3+ independent B/C sources |
| 2: Probably true | One B source, or two independent C sources, consistent with known data |
| 3: Possibly true | One C source, not yet corroborated |
| 4: Doubtful | Contradicted by the vendor (e.g. VEX "not_affected"), or only a D source |
| 5: Improbable | Contradicted by an A source |
| 6: Cannot be judged | Not enough information yet |

Implementation notes:
- Store `source_reliability` on the `sources` table. Compute `credibility` per item from corroboration links: same CVE or IOC, different source owners. Let analysts override both.
- Leak-site victim claims: always label them "claimed by <group>" and start at D3 or lower until the victim or media confirm.
- Combine with TLP (colleague §5). Optionally add an exploitation-status scale (none / PoC / weaponised / ITW), driven by §2 signals: Metasploit/Nuclei means weaponised, KEV/VulnCheck KEV/Project Zero means ITW.

---

## 14. Sources consulted this session

- EUVD API (community doc): https://github.com/cku-heise/euvd-api-doc
- CIRCL Vulnerability-Lookup: https://vulnerability.circl.lu/documentation/feeds.html , https://circl.lu/services/cve-search/
- VulnCheck KEV attribution: https://docs.vulncheck.com/community/vulncheck-kev/attribution ; rate limit: https://docs.vulncheck.com/changelog/2026-02-25
- Vulners access rules: https://vulners.com/blog/access_update_2025 ; VulDB credits: https://vuldb.com/kb/apicredits
- JVN: https://jvndb.jvn.jp/en/apis/ , https://jvn.jp/en/rss/
- CNNVD/CNVD analysis: https://www.bitsight.com/blog/chinese-vulnerability-database-analysis-cnvd-cnnvd ; https://www.recordedfuture.com/blog/chinese-mss-vulnerability-influence
- WPScan pricing: https://wpscan.com/pricing/ ; Patchstack APIs: https://docs.patchstack.com/api-solutions/ ; Wordfence free DB: https://www.wordfence.com/blog/2022/12/wordfence-free-vulnerability-database/
- Cisco openVuln limits: https://developer.cisco.com/docs/psirt/browsing-sorting-filterting-and-rate-limits
- Fortinet RSS: https://www.fortiguard.com/rss-feeds ; MSRC RSS: https://www.ghacks.net/2022/10/17/microsoft-adds-rss-feed-support-to-its-security-update-guide-service/
- ZDI RSS: https://www.zerodayinitiative.com/rss/ ; Project Zero 0-day: https://projectzero.google/0day.html
- Shadowserver FAQ: https://www.shadowserver.org/common-questions/
- ransomware.live API and T&C: https://www.ransomware.live/apidocs , https://ransomware.live/t&c ; RansomLook: https://www.ransomlook.io/about
- HIBP: https://haveibeenpwned.com/API/v3 , https://haveibeenpwned.com/subscription
- SANS ISC bot rules: https://isc.sans.edu/properbots.html
- NCSC feeds: https://www.ncsc.gov.uk/information/rss-feeds ; CERT-EU feeds: https://cert.europa.eu/publications/security-advisories-rss
- Singapore CSA alerts: https://www.csa.gov.sg/alerts-and-advisories/alerts
- Bluesky Jetstream auth change: https://atproto.com/blog/introducing-bluesky-protocol-services
- X API pricing: https://docs.x.com/x-api/getting-started/pricing ; Reddit pricing (third-party): https://www.techloy.com/reddit-api-pricing-in-2026-complete-guide-for-developers-and-businesses/
- CVE trends: https://cvemon.intruder.io/feeds , https://mondoo.com/vulnerability-intelligence/cve-trends
