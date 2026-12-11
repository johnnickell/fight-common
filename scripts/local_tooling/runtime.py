"""Retained release inventory and guarded source-removal actions."""
import argparse
import json
import os
from pathlib import Path
import subprocess
import sys

from .preparation import live_linked_checkout, resolve
from .resources import Hold, native_ids, query, require, text


def configuration(root):
    return json.loads((root / 'etc/local-tooling.json').read_text())


def selected(root, selector=None, main=False, removed=False):
    if selector is None and not main:
        selector = str(root)
    safe, checkout, project, entry = resolve(root, selector, removed)
    isolated = checkout != safe
    if not isolated:
        project = configuration(root)['project']
    return safe, checkout, project, entry, isolated


def container_inventory(root):
    # Concurrent unrelated --rm jobs may disappear between native list/inspect.
    # Retry only after a fresh list proves that exact race; an unchanged failing
    # inventory remains an error, never evidence of absence.
    for attempt in range(3):
        ids = text(['docker', 'ps', '-aq'], root).splitlines()
        try:
            return query(['docker', 'inspect', *ids], root) if ids else []
        except Hold:
            current = text(['docker', 'ps', '-aq'], root).splitlines()
            require(set(ids) != set(current), 'Docker container inventory unavailable')
    raise Hold('Docker container inventory changed repeatedly; retry after concurrent jobs finish')


def guard(root, checkout, project):
    containers = container_inventory(root)
    owned = set()
    for container in containers:
        labels = container['Config'].get('Labels') or {}
        if labels.get('com.docker.compose.project') != project:
            continue
        require(labels.get('io.fight.checkout') == str(checkout), 'Unknown/foreign project container; retain it')
        require(all(Path(mount['Source']).resolve() == checkout for mount in container['Mounts']
                    if mount['Type'] == 'bind' and mount['Destination'] == '/app'), 'Project container mounts another checkout')
        owned.add(container['Id'])
    for kind in ('volumes', 'networks'):
        for resource in native_ids(root, kind, project):
            value = query(['docker', kind[:-1], 'inspect', resource], root)[0]
            require((value.get('Labels') or {}).get('io.fight.checkout') == str(checkout),
                    'Unknown/foreign project ' + kind + '; retain it')
            if kind == 'volumes':
                require(not any(container['Id'] not in owned and any(mount.get('Name') == value['Name']
                        for mount in container['Mounts']) for container in containers), 'Volume has a foreign/stopped consumer')
            else:
                require(not any(container['Id'] not in owned and any(network.get('NetworkID') == value['Id']
                        for network in container['NetworkSettings']['Networks'].values()) for container in containers),
                        'Network has a foreign/stopped consumer')


def image_tags(root, project):
    expected = {project + '-' + role + ':latest' for role in configuration(root).get('images', [])}
    return expected & set(text(['docker', 'image', 'ls', '--format', '{{.Repository}}:{{.Tag}}'], root).splitlines())


def main(root):
    os.umask(0o077)
    parser = argparse.ArgumentParser(prog='runtime.py', description=__doc__)
    parser.add_argument('action', choices=('check-consumers', 'finish'))
    parser.add_argument('--worktree')
    parser.add_argument('--build-only', action='store_true')
    parser.add_argument('--outcome')
    parser.add_argument('--published-oid')
    parser.add_argument('--pr')
    args, argv = parser.parse_known_args()
    if args.action == 'check-consumers':
        from .source import check_consumers
        require(args.worktree and not (argv or args.build_only or args.outcome or args.published_oid or args.pr),
                'check-consumers requires only --worktree PATH')
        safe, checkout = live_linked_checkout(root, args.worktree)
        check_consumers(checkout, safe)
        print(json.dumps({'checkout': str(checkout), 'consumers_absent': True}))
        return 0
    require(not argv and args.worktree and args.outcome and args.published_oid and args.pr,
            'finish requires --worktree, --outcome, --published-oid and --pr')
    from .worktrunk import remove
    from .publication import published

    def delivery(safe, checkout, ref):
        outcome = Path(args.outcome).resolve()
        require(outcome.is_file() and checkout not in outcome.parents,
                'Record final outcomes outside disposable source first')
        published({'safe': str(safe), 'ref': ref}, args.published_oid, ref, args.pr)

    return remove(root, args.worktree, args.published_oid, delivery)


if __name__ == '__main__':
    try:
        sys.exit(main(Path.cwd().resolve()))
    except (Hold, OSError, ValueError, KeyError, subprocess.SubprocessError) as error:
        print('Runtime incomplete: ' + str(error), file=sys.stderr)
        sys.exit(1)
