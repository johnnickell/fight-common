"""Resolve native Git registrations for project-owned local tooling."""
import hashlib
import json
from pathlib import Path

from .resources import registrations, require, text


def identity(safe, checkout):
    return 'fight-wt-' + hashlib.sha256((str(safe) + '\0' + str(checkout)).encode()).hexdigest()[:12]


def resolve(root, selector=None, removed=False):
    entries = registrations(root)
    safe = Path(entries[0]['path'])
    if selector is None:
        return safe, safe, safe.name, entries[0]
    found = [entry for entry in entries if selector in
             (entry['path'], entry['branch'], Path(entry['path']).name)]
    require(len(found) <= 1, 'Ambiguous worktree; use the exact registered path')
    if found:
        checkout = Path(found[0]['path'])
        return safe, checkout, identity(safe, checkout), found[0]
    require(removed and Path(selector).is_absolute(), 'Expected a registered worktree or exact retired absolute path')
    checkout = Path(selector)
    project = identity(safe, checkout)
    locator = safe / 'var/worktrees' / project / 'locator.json'
    entry = json.loads(locator.read_text()) if locator.is_file() else None
    require(entry is None or (entry['path'] == str(checkout) and entry['project'] == project), 'Locator identity mismatch')
    return safe, checkout, project, entry


def live_linked_checkout(root, selector):
    """Confirm both sides of the Git registration before inspecting the selected directory."""
    safe, checkout, _, _ = resolve(root, selector)
    marker = checkout / '.git'
    require(str(checkout) == selector and checkout != safe and marker.is_file() and not marker.is_symlink(),
            'Expected the absolute path of a live registered linked worktree')
    top, common, admin = text(['git', 'rev-parse', '--path-format=absolute', '--show-toplevel',
                               '--git-common-dir', '--absolute-git-dir'], checkout).splitlines()
    expected_common = text(['git', 'rev-parse', '--path-format=absolute', '--git-common-dir'], safe)
    require(Path(top) == checkout and common == expected_common
            and Path(admin).parent == Path(common) / 'worktrees', 'Checkout registration mismatch')
    backlink = (Path(admin) / 'gitdir').read_text().rstrip('\n')
    require((Path(admin) / backlink).resolve() == marker, 'Checkout registration points elsewhere')
    return safe, checkout
