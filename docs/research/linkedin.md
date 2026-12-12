# LinkedIn as a threat-intel source: notes for the "Threat Intelligence Live Updates" app

Researched 2026-12-12. Public web only, no LinkedIn login or account.

**Markers**
- **[V]** verified this session: the page or feed was fetched and checked.
- **[S]** seen this session only as a search-result title and URL. LinkedIn itself could not be fetched (see below), so the page exists but its contents were not read.
- **[?]** unverified: from background knowledge, or the fetch failed.

**Fetch limitation:** every LinkedIn URL tried returned `robots_disallowed` or a reCAPTCHA "checking your browser" page [V]. So no LinkedIn page was read directly, and cadence, subscriber counts and authorship below come from search titles, URL slugs and the publishers' own sites.

**Bottom line for the app:** LinkedIn is a *discovery and human-curation* layer, not an ingestion source. Almost every org worth following on LinkedIn publishes the same content first on a blog or RSS feed, or through an API. Ingest that, and link out to LinkedIn at most.

---

## 1. LinkedIn newsletters and recurring articles (CTI, vulns, ransomware)

| Newsletter / series | Publisher | Cadence | Original or aggregated | LinkedIn URL | Off-LinkedIn machine-readable equivalent |
|---|---|---|---|---|---|
| Unit 42 Threat Intel Bulletin | Palo Alto Networks Unit 42 | Monthly (titles say "September", "November", "June") | Original, with a curated summary of Unit 42 research | linkedin.com/pulse/unit-42-threat-intel-bulletin-* [S] | unit42.paloaltonetworks.com/threat-bulletin/ (monthly pages, also as `.md`) [S]; blog RSS `unit42.paloaltonetworks.com/feed/` [V] |
| SOCRadar "On The Radar" | SOCRadar | About monthly ("Latest Cybersecurity News from October 2023") | Aggregated news plus SOCRadar commentary | linkedin.com/pulse/socradar-radar-newsletter-socradar* [S] | `socradar.io/feed/` RSS [V] (latest item was a CVE write-up dated 11 Dec 2026) |
| This Week in Cybersecurity | Cyble | Weekly | Aggregated, with Cyble research mixed in | linkedin.com/pulse/week-cybersecurity-heres-what-you-missed-cyble-global [S] | `cyble.com/feed/` RSS [V] |
| Daily Threat Intelligence | Securin Inc. (the pulse articles carry the "securin-inc" slug) | Daily/weekly rollups ("Mar 27 - Mar 31") | Aggregated CVE/threat digest | linkedin.com/newsletters/daily-threat-intelligence-7038908714254299136 [S] | Securin blog [?] |
| Threat Intelligence | Unknown author (page not readable) | ? | ? | linkedin.com/newsletters/threat-intelligence-7128118132996542464 [S] | — |
| Security Synopsis | Unknown | ? (appeared under a ransomware-weekly search) | ? | linkedin.com/newsletters/security-synopsis-7044340686887796736 [S] | — |
| Security Briefing Weekly | Unknown | Weekly (by title) | Probably aggregated | linkedin.com/newsletters/security-briefing-weekly-6989449758339657728 [S] | — |
| Cyber Security Digest | Unknown | ? | Probably aggregated | linkedin.com/newsletters/cyber-security-digest-7017052439593791489 [S] | — |
| IntSum Monthly | Unknown (the "IntSum" name suggests an intel-summary style) | Monthly | ? | linkedin.com/newsletters/intsum-monthly-7035981906596777985 [S] | — |
| The Digital Risk Digest | Unknown | ? | ? | linkedin.com/newsletters/the-digital-risk-digest-6939627771291734017 [S] | — |
| This Week in Data Breaches | UpGuard | Weekly | Aggregated breach news | linkedin.com/pulse/week-data-breaches-upguard-newsletter-* [S] | UpGuard blog [?] |
| Cyber Weekly Newsletter | Riskigy | Weekly | Aggregated | linkedin.com/pulse/cyber-weekly-newsletter-riskigy-* [S] | — |
| Daily Threat Briefing | Edward Crowder (individual) | Daily (2024 items) | Aggregated | linkedin.com/pulse/daily-threat-briefing-* [S] | — |
| Daily Threat Intelligence | Technisanct (India) | Daily (2023) | Aggregated | linkedin.com/pulse/daily-threat-intelligence-24th-april-2023-technisanct [S] | — |
| Threat Intelligence Summary | Quorum Cyber | Periodic | Original summary | linkedin.com/pulse/threat-intelligence-summary-quorum-cyber-* [S] | Quorum Cyber site [?] |
| The420.in: Cybercrime Bulletin | The420.in (India) | ? | News | linkedin.com/newsletters/the420-in-cybercrime-bulletin-7060235172029362176 [S] | the420.in site [?] |
| Monthly Threat Intel Report | TEHTRIS | Monthly | Original | Posted as company posts [S] | TEHTRIS blog [?] |
| Weekly Threat Intelligence Report | Check Point Research | Weekly (e.g. "26th January Threat Intelligence Report") | Original, curated | Shared on the CPR/Check Point pages [?] | `research.checkpoint.com/feed/` RSS [V]; weekly reports on research.checkpoint.com [S] |
| Threat Source newsletter | Cisco Talos | Weekly | Original | Shared on the Talos page [?] | blog.talosintelligence.com/category/threat-source-newsletter/ [S]; Talos RSS [V] |
| Patch Tuesday roundups | SOCRadar, Qualys, Rapid7 and others | Monthly | Original analysis | e.g. SOCRadar Patch Tuesday posts [S]; generic pulse article "Microsoft ... Patch Tuesday Fixes 70+ Vulnerabilities" [S] | Rapid7 blog tag `patch-tuesday` [S]; Qualys blog [S]; MSRC CVRF API [?] |

**APAC / Malaysia:** no dedicated LinkedIn *newsletter* was found from CyberSecurity Malaysia, MyCERT, NACSA, CSA Singapore or Group-IB. These orgs publish through company-page posts (section 2). Malaysia-focused CTI reports seen this session: SOCRadar's *Malaysia Threat Landscape Report 2026* (PDF) [S], CYFIRMA's *Malaysia Threat Landscape Report* [S], and a PwC Malaysia threat-dynamics PDF for 2026 [S]. They are off-LinkedIn and have more value than the posts that reshare them.

Most LinkedIn "newsletters" by individuals or small vendors are aggregations of BleepingComputer, The Hacker News, CISA and similar sources. They add little beyond what the app can pull from the primary sources directly.

---

## 2. Company / showcase pages that post timely advisories

| Org | LinkedIn page | Off-LinkedIn feed or API (ingest this instead) |
|---|---|---|
| CISA (US) | linkedin.com/company/cisagov [S] | CISA RSS: the subscribe page says RSS exists [V], but fetching `cisa.gov/cybersecurity-advisories/all.xml` failed with a client error, probably bot-blocking [?]. KEV JSON at `cisa.gov/sites/default/files/feeds/known_exploited_vulnerabilities.json` [?] |
| NCSC UK | Not found in search [?] | NCSC RSS page fetch failed [?] (ncsc.gov.uk/section/keep-up-to-date/rss-feeds) |
| NCSC Switzerland | linkedin.com/company/ncsc-ch [S] | [?] |
| CERT-EU | linkedin.com/company/certeu [S] | RSS `cert.europa.eu/publications/security-advisories-rss` [V] |
| CyberSecurity Malaysia (runs MyCERT) | linkedin.com/company/cybersecuritymalaysia [S]; a MyCERT staff profile was also found [S] | MyCERT advisories page `mycert.org.my/portal/advisories`: fetch failed [?], no RSS confirmed |
| NACSA Malaysia (NC4) | linkedin.com/company/nacsamalaysia [S] | `nacsa.gov.my/alert.php` (NC4 alerts and advisories) [V]. No RSS found, so the app would have to poll and parse HTML; check the site's terms first |
| CSA Singapore / SingCERT | linkedin.com/company/cyber-security-agency-of-singapore-csa- [S] | `csa.gov.sg/alerts-and-advisories` [V]: paginated HTML, no RSS found |
| Google Threat Intelligence / Mandiant | Not confirmed this session [?] | Feedburner RSS `feeds.feedburner.com/threatintelligence/pvexyqv7v0v` [V]. (The cloud.google.com `/rss/` path returns 404 [V]) |
| Microsoft Threat Intelligence | linkedin.com/showcase/microsoft-threat-intelligence/ [S] | RSS `microsoft.com/en-us/security/blog/topic/threat-intelligence/feed/` [V] |
| Cisco Talos | linkedin.com/company/cisco-talos-intelligence-group [S] | RSS `blog.talosintelligence.com/rss/` [V] |
| Palo Alto Unit 42 | linkedin.com/company/unit42 [S] | RSS `unit42.paloaltonetworks.com/feed/` [V] |
| CrowdStrike | linkedin.com/company/crowdstrike [S] | RSS `crowdstrike.com/blog/feed` [V] |
| Recorded Future | Not confirmed [?] | RSS `recordedfuture.com/feed` [V] (includes a monthly "CVE Landscape") |
| SOCRadar | linkedin.com/company/socradar (seen in post URLs) [S] | RSS `socradar.io/feed/` [V] |
| Cyble | linkedin.com/company/cyble-global [S] | RSS `cyble.com/feed/` [V] |
| CloudSEK (India/SG) | linkedin.com/company/cloudsek [S] | RSS `cloudsek.com/blog/rss.xml` [V] |
| Group-IB (SG HQ, strong APAC) | linkedin.com/company/group-ib [S] | Blog `group-ib.com/blog/` [V]; no RSS link found on the page [?] |
| Resecurity | Not confirmed [?] | Blog [?] |
| Check Point Research | Not confirmed [?] | RSS `research.checkpoint.com/feed/` [V] |
| abuse.ch | linkedin.com/company/abuse-ch [S] | Platforms: URLhaus, MalwareBazaar, ThreatFox, Feodo Tracker (empty since Operation Endgame), SSLBL, YARAify, Hunting [V]. Spamhaus has been the primary licensee since 2022 [V]. API needs a free Auth-Key [?] |
| Shadowserver Foundation | linkedin.com/company/the-shadowserver-foundation [S] | Reports API and dashboard; free network reports for owners and national CERTs [?] |
| VulnCheck | Company page not confirmed (an employee profile was seen) [S] | VulnCheck KEV (2,500+ exploited CVEs) [V]. API access needs a free community token [?] |
| FIRST | linkedin.com/company/firstdotorg [S] | EPSS API `api.first.org/data/v1/epss?cve=...` is public JSON [V] |
| Cyber Threat Alliance | linkedin.com/company/cyber-threat-alliance [S] | [?] |

---

## 3. Notable individual CTI people (public figures only)

How much each person posts on LinkedIn **was not checked**, because profiles could not be fetched. Several post more on blogs, Mastodon or Bluesky. Treat these as people for analysts to follow by hand, not as feeds.

| Name | Known for | Better machine-readable channel |
|---|---|---|
| Katie Nickels | SANS CTI instructor (FOR578), former Red Canary intel lead, Atlantic Council | Talks and blogs [S] |
| Will Thomas (BushidoToken) | CTI researcher at Equinix TAC; co-author of SANS FOR589 | BushidoToken blog [?] |
| Rebekah Brown | Co-author of *Intelligence-Driven Incident Response* | — |
| Scott J. Roberts | Co-author of *Intelligence-Driven Incident Response* | — |
| Kevin Beaumont | DoublePulsar blog; incident and threat commentary | doublepulsar.com (Medium RSS) [?] |
| Valentina Costa-Gazcón | V·ONE Labs; threat-hunting author | — |
| Johannes Ullrich | Founder of SANS Internet Storm Center | ISC diary RSS, DShield API [?] |
| Will Dormann | Vulnerability analyst, ex-CERT/CC | — |
| Florian Roth | Nextron CTO; Sigma co-creator | Sigma/signature-base GitHub (Atom) [?] |
| Troy Hunt | Have I Been Pwned | HIBP API (paid key) [?] |
| Marcelle Lee | CTI researcher and educator (profile appeared under a CTI newsletter search) | [S] |
| Fareed Fauzi (Malaysia) | Malaysian malware/CTI researcher; public profile appeared in Malaysia CTI searches | Personal blog [?] |

Source for most of the list: SOCRadar's "Meet the Top 10 CTI Experts" [V]. Other Malaysian and Singaporean practitioners appeared in search results, but they are private individuals rather than established public figures, so they are left out on purpose.

---

## 4. Groups, communities and events

- **LinkedIn Groups:** search did not surface any indexable CTI groups. Group content is login-gated and cannot be ingested [V for "not found"]. A few company pages named "Cyber Threat Intelligence" exist, but they are vendors, not communities [S].
- **FIRST CTI SIG:** this community lives on the FIRST portal (portal.first.org/g/CTI SIG), not on LinkedIn [S]. It runs a CTI blog, e.g. the 2026-09-28 post "What is CTI?" [S], and holds CTI summits [S]. FIRSTCON26 took place in June 2026 [S].
- **Cyber Threat Alliance:** company page [S].
- **Events to watch** (all announced on LinkedIn, with canonical info off-LinkedIn): FIRSTCON, FIRST CTI Symposium, SANS CTI Summit, and in Malaysia the CyberSecurity Malaysia / NACSA events such as Cyber Security Malaysia Awards, Conference and Exhibition (CSM-ACE) [?].

---

## 5. Integration reality

### Terms and law
| Item | Finding |
|---|---|
| User Agreement §8.2 ("Don'ts") | Members agree not to "scrape or copy profiles and other data from our Services through any means". Quoted by a secondary source, with the effective date given as 2025-11-03 [V-secondary, original not fetchable]. LinkedIn also blocks crawlers in robots.txt and with reCAPTCHA [V]. |
| hiQ Labs v. LinkedIn | The Ninth Circuit (April 2022) held that the CFAA's "without authorization" clause does not cover public pages. **But** in November 2022 the district court held that LinkedIn's anti-scraping user-agreement terms are enforceable as contract. In December 2022 the case ended in a consent judgment: hiQ liable (trespass to chattels, misappropriation), a **$500k judgment**, and an injunction barring further scraping [V, Morgan Lewis]. Data and code destruction was also reported [?]. **Takeaway: scraping LinkedIn is a contract and tort risk even where it isn't a CFAA crime.** |
| Marketing / Community Management API | Only registered legal entities with a commercial use case get access, after app review with a verified business email and Page super-admin verification [V]. The API manages *your own* Pages. It is **not** a way to read other orgs' feeds. Restricted uses include: no "social feed" use case (e.g. showing company updates on a website), member social-activity data stored at most 48 h and profile data 24 h, no combining with other data, no export [V, Microsoft Learn "Restricted Uses"]. |
| Native RSS | LinkedIn dropped RSS in December 2013 [S, TNW]. No native RSS exists for newsletters or company pages [?, consistent with every source]. Third-party converters such as rss.app and the chrisns/linkedin-newsletter-rss Cloudflare Worker scrape the public HTML [V], so using them inherits the §8.2 / hiQ risk. **Do not use them in production.** |

### Legal ways to use LinkedIn content
1. **Ingest the off-LinkedIn equivalent** (sections 1 and 2): RSS feeds, CERT feeds, and APIs (EPSS, KEV, abuse.ch). This is the primary path.
2. **Curated analyst review:** a human follows the pages and newsletters above in their own account and adds items by hand in the app's admin panel (title, short own-words summary, link). The app never touches LinkedIn.
3. **Link-out only:** store a URL plus a short summary written by the analyst, without copying full text. LinkedIn embed codes are available for individual public posts [?].
4. **Email newsletter parsing:** only where the publisher offers *email* subscription off LinkedIn (e.g. Unit 42 bulletin signup at start.paloaltonetworks.com [S], Talos Threat Source, F5 Labs [S]). Parse into a dedicated mailbox, e.g. with Laravel mailbox / IMAP. LinkedIn's own newsletter notification emails come from LinkedIn and fall under its terms, so avoid automated parsing of those [?].
5. **Your own org page:** if the app's organisation has a LinkedIn Page, the Community Management API may be used to *publish* the app's advisories outward. That is allowed; reading other pages is not.

### Suggested Laravel source list (from the verified feeds above)
- RSS (scheduled `Http::get` plus SimplePie or laminas-feed): Talos, Unit 42, Check Point Research, Microsoft TI, Google TI/Mandiant (feedburner), CrowdStrike, Recorded Future, SOCRadar, Cyble, CloudSEK, CERT-EU.
- JSON APIs: FIRST EPSS; CISA KEV [?]; VulnCheck KEV (token) [?]; abuse.ch URLhaus/ThreatFox/MalwareBazaar (Auth-Key) [?].
- HTML polling (check terms, cache, low rate): NACSA `alert.php`, CSA SG alerts, MyCERT advisories.
- Manual or curated: the LinkedIn newsletters and individual researchers above.
