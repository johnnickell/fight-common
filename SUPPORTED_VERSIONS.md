# Supported Fight Common release lines

The fenced JSON block is the canonical support-policy data. The table below restates it for readers;
branch existence alone does not imply support. `ends_at` is an **exclusive UTC** boundary: an unfinished
patch stops at that instant unless a separately reviewed policy change extended it beforehand. Only
the latest patch release on a supported line is maintained. End-of-life tags and branches are preserved,
not deleted or repointed.

```json
{
  "schema_version": "fight-common.supported-versions/v1",
  "lines": [
    {
      "line": "1.0",
      "branch": "1.0",
      "initial_release": {"tag": "v1.0.0", "commit": "30422097c74501f6fdcb3cb8009e2c4797afd91a"},
      "latest_release": {"tag": "v1.0.0", "commit": "30422097c74501f6fdcb3cb8009e2c4797afd91a"},
      "phase": "limited",
      "allowed_fixes": ["security", "data-loss", "critical-compatibility"],
      "ends_at": "2026-12-05T00:00:00Z",
      "successor": "1.1"
    },
    {
      "line": "1.1",
      "branch": "1.1",
      "initial_release": {"tag": "1.1.0", "commit": "1666dbaa503e40ea2fc652bccbeba22e6cda6b70"},
      "latest_release": {"tag": "1.1.0", "commit": "1666dbaa503e40ea2fc652bccbeba22e6cda6b70"},
      "phase": "limited",
      "allowed_fixes": ["security", "data-loss", "critical-compatibility"],
      "ends_at": "2027-03-13T01:24:24Z",
      "successor": "1.2"
    },
    {
      "line": "1.2",
      "branch": "1.2",
      "initial_release": {"tag": "v1.2.0", "commit": "a2cd615d9b5064c9c30e994655536176249cd73b"},
      "latest_release": {"tag": "v1.2.0", "commit": "a2cd615d9b5064c9c30e994655536176249cd73b"},
      "phase": "limited",
      "allowed_fixes": ["security", "data-loss", "critical-compatibility"],
      "ends_at": "2027-04-05T05:41:42Z",
      "successor": "1.3"
    },
    {
      "line": "1.3",
      "branch": "1.3",
      "initial_release": {"tag": "v1.3.0", "commit": "7de6cad6e8a9752973ad9f8e27e285b0c1510582"},
      "latest_release": {"tag": "v1.3.0", "commit": "7de6cad6e8a9752973ad9f8e27e285b0c1510582"},
      "phase": "limited",
      "allowed_fixes": ["security", "data-loss", "critical-compatibility"],
      "ends_at": "2027-04-12T15:10:25Z",
      "successor": "1.4"
    },
    {
      "line": "1.4",
      "branch": "1.4",
      "initial_release": {"tag": "v1.4.0", "commit": "87b9580c072f3149d574e09865daa79620c92118"},
      "latest_release": {"tag": "v1.4.2", "commit": "bec3bead3de3819521bdba4e4a36b3c5c63b2686"},
      "phase": "limited",
      "allowed_fixes": ["security", "data-loss", "critical-compatibility"],
      "ends_at": "2027-05-09T20:13:04Z",
      "successor": "1.5"
    },
    {
      "line": "1.5",
      "branch": "1.5",
      "initial_release": {"tag": "v1.5.0", "commit": "06fb5cd3720af9cf8295198f74040d95b64c5155"},
      "latest_release": {"tag": "v1.5.3", "commit": "86f304a674a8f8a1791b4a2ed739eb9733b0b5fc"},
      "phase": "limited",
      "allowed_fixes": ["security", "data-loss", "critical-compatibility"],
      "ends_at": "2027-06-12T22:39:13Z",
      "successor": "2.0"
    },
    {
      "line": "2.0",
      "branch": "2.0",
      "initial_release": {"tag": "v2.0.0", "commit": "56cf8f590f68b73b440ca77e64dd4bc977a93e2f"},
      "latest_release": {"tag": "v2.0.0", "commit": "56cf8f590f68b73b440ca77e64dd4bc977a93e2f"},
      "phase": "limited",
      "allowed_fixes": ["security", "data-loss", "critical-compatibility"],
      "ends_at": "2027-06-27T04:13:05Z",
      "successor": "2.1"
    },
    {
      "line": "2.1",
      "branch": "2.1",
      "initial_release": {"tag": "v2.1.0", "commit": "2036a913ad246544b366dc68c697596e5ce71742"},
      "latest_release": {"tag": "v2.1.0", "commit": "2036a913ad246544b366dc68c697596e5ce71742"},
      "phase": "limited",
      "allowed_fixes": ["security", "data-loss", "critical-compatibility"],
      "ends_at": "2027-06-28T03:49:12Z",
      "successor": "2.2"
    },
    {
      "line": "2.2",
      "branch": "2.2",
      "initial_release": {"tag": "v2.2.0", "commit": "7c13915cdd69eec4224d43891fee9eed09033e46"},
      "latest_release": {"tag": "v2.2.0", "commit": "7c13915cdd69eec4224d43891fee9eed09033e46"},
      "phase": "current",
      "allowed_fixes": ["bug", "security"],
      "ends_at": null,
      "successor": null
    }
  ]
}
```

| Line | Support policy after 2.2 publication | Exclusive UTC end | Latest release |
| --- | --- | --- | --- |
| 1.0 | Limited security, data-loss and critical-compatibility fixes | 2026-12-05 00:00:00 | `v1.0.0` |
| 1.1 | Limited security, data-loss and critical-compatibility fixes | 2027-03-13 01:24:24 | `1.1.0` |
| 1.2 | Limited security, data-loss and critical-compatibility fixes | 2027-04-05 05:41:42 | `v1.2.0` |
| 1.3 | Limited security, data-loss and critical-compatibility fixes | 2027-04-12 15:10:25 | `v1.3.0` |
| 1.4 | Limited security, data-loss and critical-compatibility fixes | 2027-05-09 20:13:04 | `v1.4.2` |
| 1.5 | Limited security, data-loss and critical-compatibility fixes | 2027-06-12 22:39:13 | `v1.5.3` |
| 2.0 | Limited security, data-loss and critical-compatibility fixes | 2027-06-27 04:13:05 | `v2.0.0` |
| 2.1 | Limited security, data-loss and critical-compatibility fixes | 2027-06-28 03:49:12 | `v2.1.0` |
| 2.2 | Current bug and security fixes | Not set until its successor publishes | `v2.2.0` |

The six-month clock for **each** superseded minor survives later minor releases: 1.0 does not become
end-of-life merely because 1.2 exists, nor 1.1 merely because 1.3 ships. The 1.1 deadline follows
the observed GitHub publication of `v1.2.0` at `2026-09-13T01:24:24Z`. There is no GitHub Release
for the legacy `1.1.0` tag, so its exact first-publication instant is unavailable. Its current
annotated tag carries a 2026-06-04 UTC tagger timestamp; to avoid shortening a June 4 six-month
promise, the 1.0 policy uses the end of the resulting December 4 UTC calendar day. This is a
declared support boundary, **not** proof of the actual tag-push/publication instant. If later
publication evidence appears, extend this boundary through a reviewed change before it expires.

The historical `v1.0.0` tag is lightweight. The authoritative published 1.1 baseline is the bare
annotated `1.1.0` tag (not the different lightweight `v1.1.0`). TASK-00101's authorship rewrite
changed its tag object to `7b8e53a14eba4fb12f1d49139ca25d649248e507` and peeled commit to
`1666dbaa503e40ea2fc652bccbeba22e6cda6b70`; older ADR/manifest identities describe the
pre-rewrite graph. The existing `1.1` branch does **not** point at that canonical release commit.
Supporting a line does not authorize patching from a mismatched base: reconcile the maintenance
branch, ancestry, review and signing requirements before attempting a 1.1 patch. Do not replace
published refs to accomplish that.

[`v1.3.0`](https://github.com/johnnickell/fight-common/releases/tag/v1.3.0) was published on GitHub at
`2026-10-05T05:41:42Z`. Its signed annotated tag peels to the exact `main` release merge recorded above;
the `1.3` maintenance branch starts at that same commit. The six-calendar-month limit on 1.2 ends
exclusively at `2027-04-05T05:41:42Z`. The 1.0 and 1.1 windows remain in force until their own
published boundaries and their branches are preserved, not removed early. A branch by itself is
not evidence that a line is supported. Support for multiple older minors during their own windows
does not waive the 1.x public API compatibility promise for current releases.

[`v1.4.0`](https://github.com/johnnickell/fight-common/releases/tag/v1.4.0) was published on GitHub at
`2026-10-12T15:10:25Z`. Its signed annotated tag peels to `87b9580c072f3149d574e09865daa79620c92118`,
the exact certified `main` release merge. The protected `1.4` maintenance branch starts at that
same commit. The six-calendar-month limit on 1.3 ends exclusively at `2027-04-12T15:10:25Z`;
1.0, 1.1 and 1.2 retain their existing deadlines and branches. Publication and support-line
classification do not qualify downstream applications or erase the explicitly approved 1.4
StreamId compatibility exception; follow the [migration notice](docs/event-sourcing.md#streamid-minor-upgrade-notice).

[`v1.4.1`](https://github.com/johnnickell/fight-common/releases/tag/v1.4.1) was published on GitHub at
`2026-11-04T19:33:17Z` as an immutable release with no uploaded assets. Its signed annotated tag object
`7e1c2fc1989fdf3fef99ddbe4ef74488856318d1` peels to the exact certified `main` release commit
`a482c220d312d2ef7762c3f0d85d9fb76a7021fa`; Packagist source and dist references match that commit.
At publication it superseded 1.4.0 as the maintained patch of the same current line without starting a
successor-minor support clock or changing existing deadlines, requirements or 1.4.0 upgrade guidance.
Representative installed-package verification does not qualify downstream application adoption.

[`v1.4.2`](https://github.com/johnnickell/fight-common/releases/tag/v1.4.2) was published on GitHub at
`2026-11-08T22:01:50Z` as an immutable release with no uploaded assets. Its signed annotated tag object
`8d0c15321b9773c68a78155a51d02ba177235b07` peels to exact certified maintenance commit
`bec3bead3de3819521bdba4e4a36b3c5c63b2686`. Packagist source/dist references and a fresh registry-installed
production consumer match that commit. At that publication checkpoint it superseded 1.4.1 as the latest
maintained patch; 1.4 was current and all earlier exclusive UTC boundaries remained unchanged. Prepared 1.5.0
notes did not start a successor-minor clock. This verifies representative package installation, not downstream
application adoption.

[`v1.5.0`](https://github.com/johnnickell/fight-common/releases/tag/v1.5.0) was published on GitHub at
`2026-11-09T20:13:04Z` as an immutable stable/latest release with no uploaded assets. Its signed annotated tag
object `ef493612628e9f527bbab8ae5f114c39164df2d3` peels to exact certified `main` release commit
`06fb5cd3720af9cf8295198f74040d95b64c5155`. Packagist source/dist references and a fresh default-registry
production installation/representative consumer match that commit. The 1.5 maintenance branch must start at
that signed release commit and retain the normal maintenance protections. At publication, 1.5 became current
and 1.4 moved to limited fixes until the exclusive six-calendar-month UTC boundary `2027-05-09T20:13:04Z`.
Lines 1.0–1.3 keep their existing deadlines and branches. This publication neither removes deprecated APIs nor qualifies downstream
application adoption.

## 1.5 maintenance publications

[v1.5.1](https://github.com/johnnickell/fight-common/releases/tag/v1.5.1) and
[v1.5.2](https://github.com/johnnickell/fight-common/releases/tag/v1.5.2) were published on November 13 and
December 2, 2026 UTC, respectively. [v1.5.3](https://github.com/johnnickell/fight-common/releases/tag/v1.5.3)
superseded them on `2026-12-03T01:43:30Z` as the latest stable, immutable release with no uploaded assets.
Its signed annotated tag peels to the exact certified `1.5` commit `86f304a674a8f8a1791b4a2ed739eb9733b0b5fc`.
Packagist source and dist references and a clean production consumer install matched that commit.
The patch did not change any support window or the 1.5 initial-release baseline.

## 2.0 publication and maintenance branch

[`v2.0.0`](https://github.com/johnnickell/fight-common/releases/tag/v2.0.0) was published on GitHub at
`2026-12-12T22:39:13Z`. Its signed annotated tag object `7e0ee273008fd43a453a201500f6b851d6af89ce`
peels to release commit `56cf8f590f68b73b440ca77e64dd4bc977a93e2f`. Line 2.0 became current at publication.
Its publication moved 1.5 to security,
data-loss and critical-compatibility fixes for six calendar months, ending exclusively at
`2027-06-12T22:39:13Z`. The `1.5` branch and latest patch `v1.5.3` are unchanged, as are earlier lines and deadlines.

The protected [`2.0` maintenance branch](https://github.com/johnnickell/fight-common/tree/2.0) was created
on 2026-12-14 at that exact release commit. The release operator verified the remote ref and the active
maintenance rules after creation.

## 2.1 publication and maintenance branch

[`v2.1.0`](https://github.com/johnnickell/fight-common/releases/tag/v2.1.0) was published on GitHub at
`2026-12-27T04:13:05Z`. Its signed annotated tag peels to release commit
`2036a913ad246544b366dc68c697596e5ce71742`. Line 2.1 became current at publication. Its
publication moved 2.0 to limited security, data-loss and critical compatibility fixes through
the exclusive UTC boundary `2027-06-27T04:13:05Z`. Earlier support windows retain their recorded dates.

The protected [`2.1` maintenance branch](https://github.com/johnnickell/fight-common/tree/2.1) starts
at the signed release commit. The [active ruleset](https://github.com/johnnickell/fight-common/rules/30605988)
applies deletion protection, pull request rules and code quality checks.

## 2.2 publication and maintenance branch

[`v2.2.0`](https://github.com/johnnickell/fight-common/releases/tag/v2.2.0) was published on GitHub at
`2026-12-28T03:49:12Z`. Its signed annotated tag object `c0de4b182f7a68fe3de9c727be4ab65c96e088f9`
peels to release commit `7c13915cdd69eec4224d43891fee9eed09033e46`. Line 2.2 is current for bug and
security fixes. Its publication moved 2.1 to limited security, data-loss and critical compatibility fixes
through the exclusive UTC boundary `2027-06-28T03:49:12Z`. Earlier support windows retain their recorded dates.

The protected [`2.2` maintenance branch](https://github.com/johnnickell/fight-common/tree/2.2) starts
at the signed release commit. The [active ruleset](https://github.com/johnnickell/fight-common/rules/30717167)
applies deletion protection, pull request rules and code quality checks.
