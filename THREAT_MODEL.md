# AVideo threat model

This document describes the trust boundaries and deployment assumptions to verify before reporting a security issue in AVideo. It is intended for maintainers, researchers and automated reviewers. A suspicious function, missing local check or scanner warning is a starting point for investigation; a report must establish the capability gained across a real security boundary.

Reviewed against Streamer revision `8d6622eecff1` on 2026-12-05. Source references below are investigation entry points, not a certification of every caller or deployment. Recheck the revision, configuration and independently deployed components for each review.

## How to use this document

Read [the repository guidance](.github/copilot-instructions.md) and [security instructions](.github/instructions/avideo-security.instructions.md) before reviewing code. When available, also read `.github/prompts/avideo-security-advisory-triage.prompt.md` completely: it is the canonical policy for classification, fix decisions, regression analysis and advisory handling. That prompt can be local-only and absent from a fresh clone; follow the fallback in the repository guidance. This document supplies architectural context and evidence requirements rather than replacing that policy.

Use the relevant sections below to test both the reported issue and the explanation for the existing behavior. An accepted design trade-off is scoped to the described behavior. It does not establish that a different endpoint, credential leak or newly demonstrated consequence is safe. Likewise, an existing `SECURITY REVIEW` comment records a previous assessment; verify that its assumptions still hold.

## System and deployment boundaries

| Component | Responsibility and boundary | Source to inspect |
| --- | --- | --- |
| Streamer | Website, users, permissions, catalogs, administration and plugin dispatch. Browser sessions and user IDs belong to this installation. | [README](README.md), [bootstrap](objects/include_config.php), [users](objects/user.php), [plugin loader](plugin/AVideoPlugin.php) |
| Web Encoder | Separate application with its own database, administrative role, queue, media processing and callbacks. One Encoder can serve multiple independent Streamers. | Local source: `.compose/encoder/`; inspect its `objects/login.php`, `objects/Encoder.php` and `view/queue.php` |
| Local Encoder and mobile/API clients | Independent clients with their own authentication and transport behavior. Do not assume an interactive browser session, CAPTCHA, 2FA prompt or browser CSRF token is available. | [client recognition](objects/functionsAVideo.php), [API entry points](plugin/API/), actual client source when available |
| Live server and workers | External RTMP/HLS server, FFmpeg processes, restream destinations, recording and background jobs. Callback reachability is different from an ordinary page request. | [Live](plugin/Live/Live.php), `plugin/Live/on_*.php`, [process helpers](objects/functionsExec.php), actual live-server configuration |
| Media delivery | Local files, XSendFile, HLS keys, storage providers, CDN and caches can serve content independently of a PHP watch page. | [media template](objects/htaccess_for_videos.conf), [download handler](view/xsendfile.php), actual web-server/storage configuration |
| Plugins and external services | Enabled plugins extend permissions and data flows. Payment, OAuth, socket and AI services have distinct credentials and contracts. | Relevant plugin source, configuration and deployed service implementation |

Paths under `.compose/`, several paid plugins and generated runtime files are ignored by the core repository. Their absence from `git ls-files` does not establish that they are absent from an installation. Record each relevant repository root, commit/version and enabled state. Missing component source is a coverage limitation, not evidence about its behavior.

Do not assume that components share a host, database, administrator, secret, origin or release. In particular, Streamer A must not gain Streamer B's credentials, jobs, files or callbacks through a shared Encoder. A fix must preserve independent operation and keep security state associated with the correct Streamer, user and job.

## Principals and trust assumptions

| Principal | Assumption | What still needs verification |
| --- | --- | --- |
| Anonymous visitor or external website | Untrusted; can choose request data and spoof ordinary HTTP headers. | Reachability, ambient cookies, transformations and actual consequences. |
| Ordinary authenticated user, uploader or broadcaster | Trusted only for capabilities actually granted to that account. A compromised ordinary account is an in-scope starting point. | Ownership, groups, payment rules, upload/stream permissions and cross-user effects. |
| Delegated staff | The maintainer treats deliberate actions inside an admin-granted `Permissions::can*()` management area as trusted staff actions. | Exact grant and resource scope; missing checks, involuntary actions and operations on real administrator accounts remain separate boundaries. |
| Streamer administrator/site owner | Deliberate use of granted configuration and management powers is trusted administration. | CSRF, untrusted imported content, restricted demo mode and effects outside the administrator's authority. |
| Encoder administrator | Separate infrastructure privilege; a Streamer administrator is not automatically an Encoder administrator. | Encoder-local `streamers.isAdmin` versus `isStreamerAdmin`, session and administrative CSRF checks. |
| API integration or callback sender | Possession of a credential authorizes its documented purpose, not every operation the server can perform. | Issuer, recipient, scope, expiry, replay, binding and allowed side effects. |
| Installation operator or holder of core configuration secrets | Existing control of an installation-wide signing key, salt or database credentials is an already-compromised installation assumption. | Whether the reported path itself discloses or recovers that secret; effects on another installation. |

Staff trust is specific. [Permissions](plugin/Permissions/Permissions.php) distinguishes video administration, video moderation, user management, user-group management, uploading and streaming. Do not equate a normal upload/stream grant with unrestricted administration. A deliberate group-management action is different from an ordinary user reaching that action without the grant, or an external site causing the staff member's browser to perform it. Delegated user management does not itself authorize promotion to, impersonation of or destructive changes to a real administrator account.

The existence of privileged settings is not evidence of privilege escalation. For example, Encoder-admin command templates are infrastructure configuration. Determine who can save them before alleging remote command execution. Conversely, an endpoint reaching that configuration without the intended role check warrants normal investigation.

`$global['disableAdvancedConfigurations']` explicitly restricts sensitive administration, including installations exposing an admin account for demonstration. Verify [the restricted settings](objects/dangerousConfigurations.php) and every relevant save/runtime path; ordinary administrator trust does not dismiss a violation of this configured restriction.

### First-party AI service

The maintainer's model treats generated output from the first-party AI service as trusted service data. Influencing its input (audio, frames, titles or descriptions) is not treated as directly writing its generated output, including reports based on steering that output. This is a project-specific trust decision, not a general guarantee about AI-generated text.

Verify the actual writer and authenticated callback at [AI receiveAsync](plugin/AI/receiveAsync.json.php). Direct user-input copies, a non-admin writer, a disclosed callback credential or an authentication/scope defect are different claims and must be evaluated normally. Do not generalize this trust decision to arbitrary remote responses, imported metadata, socket peers or unrelated services.

## Assets and security objectives

Protect account identity and privileges; user privacy; installation and integration secrets; payment and wallet integrity; server files and execution; tenant/job isolation; and the availability of publishing, encoding and playback.

Classify the exact returned data or changed state before assessing impact:

| Data or effect | Required distinction |
| --- | --- |
| Passwords/hashes, reusable login values, session IDs, reset tokens, stream keys, API/storage/payment credentials | Credentials can grant access. Identify who can obtain and use them, where, and for how long. An encoded/encrypted value may still be reusable as a credential. |
| Emails, contact details, profile settings or joined owner rows | Distinguish intentionally computed public identification from unconditional raw user-column disclosure. Inspect nested objects and decoded settings as well as the top-level response. |
| Title, description, poster, category, comment, count, ordinary identifier or watch-page link | Often intentionally public metadata. Establish whether it reveals something protected beyond the normal catalog; an identifier alone does not prove playback or another authorized action. |
| Direct source URL, HLS key, download token or file bytes | Determine whether the value actually permits access and whether that access is newly granted under the deployment's media model. Account for static serving and authorized prior distribution. |
| Write, upload, shell execution or server-side fetch | Establish the permitted destination and capability, actual process context and effect. An authorized media upload is different from executable upload or writing outside its allowed directory. |
| Counter or configuration listing | Check payment, permission, moderation, privacy and audit dependencies. A non-sensitive count has different impact from a balance, entitlement or member list. |

No disclosure is needed for a real integrity or availability issue. Prove the unauthorized action or realistic service impact instead. Separate evidence of a resource-intensive operation from proof that a caller can cause meaningful exhaustion under the applicable limits.

## Content discovery, playback and delivery

### Metadata and playback are separate contracts

The API intentionally supports public frontends and mobile clients. Ordinary metadata, including comments, may be returned without `APISecret` or `video_password`. A video's password does not imply that its title, thumbnail and comments are confidential. A watch-page link is not automatically a playable source.

Inspect [API response construction](plugin/API/API.php), including `get_api_video()`, `get_api_comment()` and `filterVideoSources()`, and [playback rules](objects/PlaybackAccess.php). Determine the applicable status, group, password, subscription, rental and plugin checks for the specific route. Do not infer that a check with “watch” in its name enforces all of these conditions.

Public metadata does not justify returning raw `users` columns or integration settings. Trace the actual serializer and cleanup helpers; a sanitized top-level video does not prove that `next_video`, `relatedVideos`, program members, comments or cached section responses are sanitized.

### Unlisted, private and login-to-browse are different

- **Unlisted** generally means accessible by link and omitted from normal discovery. Learning a guessable ID alone does not demonstrate crossing an authentication boundary. Additional password, group or payment restrictions must be evaluated separately.
- **Private/group-restricted content** has actual visibility rules. Show which resource and which specific rule the reported route violates; distinguish descriptive metadata from newly obtained content or credentials.
- **Login-to-browse** (`CustomizeUser::getStart()`) is a page-render policy with intentional crawler and integration behavior. It is not a promise that every JSON, RSS, sitemap or API catalog disappears. Inspect the actual fields and page/source access rather than assuming every route shares the hook.

Reassess separately if a route exposes genuinely private membership, PII, credentials or a distinct bulk-enumeration capability. An accepted metadata exception is not a blanket exception for everything stored in the same row.

### Programs, playlists and series

A program is a playlist. A series is a library item associated with that playlist. The library item's status, the playlist's privacy and each member video's playback rules are distinct state. Changing one does not necessarily change the others.

Inspect [PlayList](objects/playlist.php), [PlayLists](plugin/PlayLists/), and the relevant API/web player paths. `PlayList::canSee()` implements public/unlisted/owner visibility; `API::canSeeSeriePlaylist()` adds explicit administrator/API-secret handling. Do not assume every direct caller of `canSee()` has those same exceptions.

For a report about series members:

1. Establish who owns the playlist and who can change its privacy, association, member list or suggested status. Read the HTTP write path, not only a setter.
2. Separate member references (IDs/order) from enriched member titles, owner fields, sources and playable playlist output.
3. Trace the follow-up resolution. A catalog reference is not proof that a client can obtain the referenced private member's details or media.
4. Check API `program`, series `playlist`/`relatedVideos`, web playlist expansion, homepage sections and cache-hit paths independently.

In particular, `get_api_suggested_programs()` has a maintainer-accepted staff-curated discovery contract. Its lightweight member list uses `getVideosIDFromPlaylistLight()`; the series-details API applies a separate visibility check. The current marker explains this narrow distinction. It does not authorize returning enriched private members from other routes or omitting their existing visibility checks. Check the current query/projection before claiming that the lightweight response contains only references.

Adding a password-protected video to a watchable playlist also has an accepted sharing contract, documented at `get_api_video_from_program()`. Verify the insertion gate and web player's existing behavior before treating that specific playlist flow as a missing per-member password check. Do not extend this exception to unrelated catalog feeds, stored password disclosure, group/payment restrictions or arbitrary unauthorized playlist modification.

### Static media and optional file protection

The default [media template](objects/htaccess_for_videos.conf) intentionally allows static media delivery. Watch-page restrictions do not by themselves establish per-request filesystem/CDN authorization. Previously delivered direct media URLs are not promised to become unusable when the video's page privacy changes. Filename disclosure and a new arbitrary file-read capability are different claims.

File-layer access control is an opt-in deployment feature, such as SecureVideosDirectory with the required Apache/XSendFile setup. Inspect the installed plugin version, actual rewrite rules and real serving backend. Enabling a plugin in PHP does not prove that a CDN, object store or separate Nginx server enforces it. See the wiki's SecureVideosDirectory and media-directory guides for setup details.

This default does not excuse accessible configuration files, database dumps, logs containing secrets, path traversal, newly exposed credentials or a defect in explicitly enabled file protection. Verify media/key/token protection at the layer that serves the resource. Avoid claiming that media protection is DRM or prevents an authorized viewer from saving or recording content.

The live HLS key handler [authorizeKeyAccess.php](plugin/Live/authorizeKeyAccess.php) has a separate, narrowly accepted availability trade-off: its high-load fail-open behavior and broad AVideo client recognition preserve ongoing playback. Check its documented conditions and actual deployment before reporting the same design again. This decision does not authorize fail-open behavior for account, payment, configuration or other credential access.

## Bootstrap, authentication and data flow

Normal PHP requests load shared protections through [include_config](objects/include_config.php), but applicability and ordering must be demonstrated for the reported entry point.

- Read [objects/security.php](objects/security.php) completely. Record which request containers and fields it transforms, including `_id` handling. These filters are neither universal validation nor ownership checks.
- Trace raw JSON, base64/JSON decoding, plugin hooks, CLI/in-process includes and assignments after bootstrap. `inputToRequest()` can populate `$_REQUEST` after the initial filtering pass; protection of an earlier value does not prove protection of a later one.
- Trace [User::loginFromRequest()](objects/user.php), session restoration and plugin startup before interpreting `User::isLogged()`. An authenticated session does not prove that credentials in this request were checked, or that they identify the same account. Inspect the request-credential flags and account-switch behavior.
- For Encoder callbacks, inspect `useVideoHashOrLogin()` and `Video::getVideoIdHash()` together: verify the authenticated identity, allowed video operation, issuer binding and legacy behavior. A video identifier and a login-capable value are different assets.
- Check authorization before the first side effect, including helper/plugin side effects. A hidden button, editor-page guard or later error response does not prove that a directly callable write endpoint refused the operation.

### CSRF, caller recognition and rate limits

Shared `autoCSRFGuard()` and `autoRateLimitGuard()` are invoked for `.json.php` entry points during bootstrap. Inspect [their implementations](objects/functionsSecurity.php), the actual script path, built-in and operator exemptions, cookies and request flags. Their existence does not prove that a specific request is covered; absence of a local guard does not prove it is uncovered. Non-`.json.php` mutations require their own investigation even when they return JSON.

User-Agent checks, crawler exemptions, loopback/private-network handling and forwarded headers support established integrations. Ordinary header strings are not cryptographic identities. Show what capability relying on the string grants in the particular path. Preserve intentional media/client compatibility when fixing a demonstrated boundary violation; do not broaden a narrow accepted exemption into a general authentication assumption.

For CSRF, show that a realistic browser request carries the victim's authority and reaches a state change despite applicable controls. A command-line request with manually chosen headers is not equivalent to a cross-site browser request. For server callbacks, examine their own credentials and validation rather than requiring browser interaction by default.

Rate limits can constrain repeated guessing or resource abuse. They do not establish ownership, authenticate a callback or correct a single-request authorization defect. Verify applicable limits and trusted-proxy/IP behavior before treating them as mitigation.

## Other boundaries requiring explicit evidence

| Surface | Evidence to establish |
| --- | --- |
| HTML, DOM, JavaScript, CSS and URL rendering | Actual writer, transformations, output context and browser sink, including later template/coercion steps. JSON serialization or escaping for one context does not establish safety in another. Distinguish deliberate trusted editing from lower-privileged stored input reaching another user's browser. |
| SQL and database operations | Actual query construction after bootstrap, bound values versus dynamic identifiers/order/limit fragments, reachable rows and read/write consequences. Quote removal alone is not parameterization; a dynamic SQL fragment alone is not proof of controllable query structure. |
| URL fetch, SSRF and redirects | Who selects the URL; actual request helper/process; scheme, resolution, redirects and final destination; whether a prohibited connection occurs and whether content returns. Private-network integrations are supported, so identify the allowed host/job scope instead of assuming every private URL is forbidden. |
| FFmpeg, downloader and file operations | Actual argument construction, shell versus argument-array execution, URL protocols, escaping/validation, working directory and destination. Do not infer shell execution merely from command-like text. |
| Tokens and encrypted values | Complete issuance-to-use path, authenticated integrity, purpose, tenant/user/job binding, expiry and replay behavior. Encryption or successful decoding alone is not proof of authorization. A legitimate API or callback credential is not equivalent to possession of the installation's core signing secret. |
| Payment and OAuth callbacks | Verified provider event/token, local account/order/amount/environment binding, idempotency and committed entitlement. A browser success page or locally running sender does not prove provider confirmation. |
| Socket messages | Actual deployed server implementation, who can send each message, audience and browser sink. PHP-side filters may not run on the Node relay path. Treat peer-controlled messages separately from authenticated service output. |
| Caches and aggregate responses | Both fresh and cached data, nested rows, identity/visibility context, invalidation after privacy changes, and outer homepage/HTTP snapshots. A fixed database query does not prove an old serialized response is safe. |

## Evidence required before reporting

Build an evidence record that lets another reviewer reproduce the reasoning without trusting the report's title or severity:

```text
Revision/component/plugin versions and relevant deployment configuration:
Claimed defect and exact source locations:
Principal, credentials and capability already held:
Input provenance, write permissions and transformations:
Reachable entry point, rewrites, bootstrap and actual callers:
Existing authentication, authorization and other applicable controls:
Boundary crossed and victim/resource outside the principal's authority:
New capability or exact data/state obtained:
Local reproduction or complete source proof, with a negative control:
Accepted design decision checked, and why it applies or does not:
Fresh/cache/nested-response paths checked:
Confirmed facts, plausible concerns and missing evidence:
Actual impact, independent severity rationale and canonical classification:
Relevant legitimate flows, regression risk and validation limits:
```

Use `CONFIRMED` for behavior established by code or execution and `PLAUSIBLE` for an unresolved hypothesis; use the canonical policy's classification for the final decision. A confirmed mechanism can still be intentional behavior, an already-fixed historical issue or a functional bug without the claimed security consequence. When a required link remains unknown, retain that uncertainty rather than declaring either a vulnerability or a false positive.

Do not copy a claimed CWE, severity or CVSS score without deriving it from the verified privileges, prerequisites, interaction and consequences. Maintainer fix priority, evidence confidence and vulnerability severity are separate assessments. A compatibility-based decision to defer a real issue does not make it a false positive or erase its impact.

## Validation and maintenance

Use local, isolated fixtures within the authorized scope. Do not execute supplied report scripts or probe production/third-party services just because a report provides a URL. Keep real secrets and personal data out of reproductions and documentation.

For any authorized correction, demonstrate the failure before the correction and success afterward, and exercise the legitimate callers affected by the change. Reuse existing helpers and relevant regression coverage. Useful starting points include `tests/Security/ApiSeriePlaylistVisibilityTest.php`, `ApiVideoFromProgramPasswordTest.php`, `OwnerUserFieldsMissedSitesTest.php`, `EncoderCallbackCsrfSessionTest.php` and `DisableAdvancedConfigurationsTest.php` in the same directory. Read what each test actually executes; source-string assertions, stubs and passing lint are not end-to-end proof.

State `NOT VERIFIED` for integrations not exercised, such as multiple real Streamers sharing one Encoder, actual RTMP/HLS delivery, native mobile clients, CDN/storage authorization or provider sandbox flows. Confirmed code behavior and live integration validation are different evidence levels.

Maintain this model when trust boundaries, credentials or accepted contracts change. Keep user-facing setup and detailed operational/engineering guides in the separate AVideo wiki; this root file is the requested security-review entry point. Follow the canonical review/correction/handoff requirements when producing a review prompt. This document grants no permission to commit, deploy, change services, publish an advisory or contact anyone; follow the user's actual task scope.
