# Python tooling inventory

Normal development on `develop` does not require host Python. Follow [local tooling](LOCAL_TOOLING.md)
for Git, Docker and host PHP requirements. Planning and lifecycle wrappers run in PHP; neither ordinary
`bin/down` nor direct PHP receipt recovery automatically calls Python.

| When | Where Python runs | What uses it |
| --- | --- | --- |
| Preview, build or validate docs | Selected checkout's docs image | `bin/docs` runs MkDocs; during validation the PHP README validator calls Python-Markdown to render HTML and heading IDs. The identity, site and Pages workflow validators run in PHP. `FIGHT_COMMON_DOCS_PYTHON_IMAGE` overrides the image tag, not the host interpreter. |
| Build or qualify the docs image's trust inputs | Pinned Python base or disposable docs image | `etc/docker/python/Dockerfile` checks pip's vendored certifi and the loaded OS roots before fetching pinned dependencies, then checks the installed certifi separately. The [manual trust audit](LOCAL_TOOLING.md#qualify-build-runtimes-and-tls-trust) inspects all three bundles. The PHP image checks its OS bundle with PHP, not Python. |
| Inventory or recover historical run evidence (optional) | Host Python 3.11+ | The installed `fight-run-cleanup` tool is for [historical run evidence](LOCAL_TOOLING.md#historical-run-evidence), not normal Build or Land. Inventory is read-only; applying an exact batch needs separate authorization. |
| Recover one known receipt for a retired creator with no surviving locator | Host Python 3 | The receipt owner explicitly uses the [legacy database fallback](LOCAL_TOOLING.md#fallback-for-a-retired-creator-without-a-locator). It locks and journals one receipt; it cannot create databases, scan receipts or tear down Compose. Do not manufacture a locator or edit the receipt to bypass a hold. |
| Maintain the older 1.4 line | Host Python 3 in the matching maintenance checkout | [Maintenance-line database tooling](../maintenance-tooling.md) uses that checkout's native locator, not `develop`'s Compose commands. |

`etc/docker/python/requirements.txt` lists the exact docs dependencies. The installed `ghp-import` is an
upstream MkDocs dependency, not Common's publication path. The [Pages workflow](../../.github/workflows/docs.yml)
uploads the validated artifact and deploys only on a push to `main`.

The tracked `scripts/__init__.py` is an inert package marker with no tracked caller; it is neither a host
prerequisite nor a reason to retire the separate legacy receipt reader. See
[TASK-00327's historical audit](../../planning/tasks/archive/00327-TASK.md#completion-notes) for the earlier
source trace and its verification limits. Release procedures and recovery belong in the [release guide](../../release/README.md).
