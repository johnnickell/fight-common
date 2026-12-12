"""Retained release inventory; native checkout operations live in host PHP."""
import json
from pathlib import Path

from .preparation import resolve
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
