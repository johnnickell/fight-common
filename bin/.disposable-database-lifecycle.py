#!/usr/bin/env python3
"""Recover one historical database receipt for a retired checkout with no locator."""
import argparse
import fcntl
import hashlib
import json
import os
from pathlib import Path
import stat
import subprocess
import sys
import tempfile
import time


class Hold(Exception):
    pass


def fingerprint(value):
    return hashlib.sha256(json.dumps(value, sort_keys=True).encode()).hexdigest()


def require(condition, message):
    if not condition:
        raise Hold(message)


def container_identity(value):
    identity = {key: value[key] for key in ('Id', 'Name', 'Created', 'Image', 'Config', 'HostConfig', 'Mounts')}
    identity['HostConfig'] = dict(identity['HostConfig'])
    # Docker normalizes this unset Boolean from false to null at first start.
    # Both retain OOM killing; true is deliberately a different identity.
    if identity['HostConfig'].get('OomKillDisable') is None:
        identity['HostConfig']['OomKillDisable'] = False
    return fingerprint(identity)


def volume_identity(value):
    return fingerprint({key: value.get(key) for key in ('Name', 'CreatedAt', 'Driver', 'Mountpoint', 'Labels', 'Options', 'Scope')})


class Lifecycle:
    def __init__(self, docker, receipt_path, state):
        self.docker = docker
        self.receipt_path = receipt_path
        self.state = state

    def save(self):
        fd, temporary_receipt_path = tempfile.mkstemp(prefix='.database-', dir=self.receipt_path.parent)
        try:
            with os.fdopen(fd, 'w') as output:
                json.dump(self.state, output, indent=2)
                output.write('\n')
                output.flush()
                os.fsync(output.fileno())
            os.replace(temporary_receipt_path, self.receipt_path)
            directory = os.open(self.receipt_path.parent, os.O_RDONLY)
            try:
                os.fsync(directory)
            finally:
                os.close(directory)
        finally:
            if os.path.exists(temporary_receipt_path):
                os.unlink(temporary_receipt_path)

    def run(self, *args):
        result = subprocess.run([self.docker, *args], capture_output=True, timeout=120)
        self.state.setdefault('commands', []).append({'operation': list(args[:2]), 'argv_sha256': fingerprint(args),
            'exit': result.returncode, 'stdout_sha256': hashlib.sha256(result.stdout).hexdigest(),
            'stderr_sha256': hashlib.sha256(result.stderr).hexdigest()})
        self.save()
        require(result.returncode == 0, 'Docker command failed; retain exact resources and inspect receipt')
        return result.stdout.decode().strip()

    def inspect(self, kind, identity):
        return json.loads(self.run(kind, 'inspect', identity))[0]

    def containers(self):
        ids = self.run('container', 'ls', '--all', '--no-trunc', '--quiet').splitlines()
        return [self.inspect('container', identity) for identity in ids]

    def capture_mounts(self, entry):
        require(self.state.get('authority') and self.state.get('data') == 'disposable', 'missing original discard authority/data classification')
        original = entry.get('created_observation')
        require(original and entry.get('identity') == container_identity(original)
            and original['Id'] == entry['id'] and original['Name'] == entry['name']
            and original['Mounts'] == entry['mounts'], 'missing/contradictory original creator identity and mounts')
        intents = self.state.get('creation_intent', {})
        require(any(isinstance(value, dict) and '/' + value.get('name', '') == entry['name']
            and value.get('image') == original['Config']['Image'] for value in intents.values()), 'creator does not match original allocation intent')
        mounts = entry['mounts']
        require(all(mount['Type'] == 'volume' and mount.get('Name') for mount in mounts), 'unexpected/unknown database mount')
        expected = {(mount['Name'], mount['Destination']) for mount in mounts}
        require(len(expected) == len(mounts), 'ambiguous original mounts')
        require(set(original['Config'].get('Volumes') or {}) == {mount['Destination'] for mount in mounts}, 'mounts differ from original declarations')
        recorded = [volume for volume in self.state['volumes'] if volume['creator'] == entry['id']]
        require(len(recorded) == len({(volume['name'], volume['destination']) for volume in recorded})
            and all((volume['name'], volume['destination']) in expected for volume in recorded), 'contradictory volume inventory')
        missing = expected - {(volume['name'], volume['destination']) for volume in recorded}
        # Version-1 receipts that already captured every mount and its identity
        # remain recoverable after creator loss; absence of a new flag alone does
        # not erase that original complete evidence. Explicit false remains a hold.
        image_recorded = any(item['id'] == original['Image'] for item in self.state['images'])
        incomplete = (missing or any(not volume.get('identity') for volume in recorded)
            or entry.get('capture_complete') is False or not image_recorded)
        if incomplete:
            # Only the SAME still-present, fingerprinted creator can complete an
            # interrupted capture. Never infer a replacement volume after its loss.
            current = self.inspect('container', entry['id'])
            require(container_identity(current) == entry['identity'], 'original creator changed; capture remains incomplete')
            entry['capture_complete'] = False
            for name, destination in sorted(missing):
                self.state['volumes'].append({'name': name, 'creator': entry['id'],
                    'destination': destination, 'identity': None, 'data': 'disposable'})
            self.save()
            image = self.inspect('image', original['Image'])
            require(set(original['Config'].get('Volumes') or {}) == {mount['Destination'] for mount in mounts}
                and set(image['Config'].get('Volumes') or {}) == {mount['Destination'] for mount in mounts}, 'mounts differ from original image declarations')
            if not any(item['id'] == original['Image'] for item in self.state['images']):
                self.state['images'].append({'id': original['Image'], 'size_bytes': image['Size'],
                    'use': entry.get('image_use', 'unknown'), 'disposition': 'retain',
                    'reason': 'base image and shared layers are not disposable by workload association'})
                self.save()
            for volume in self.state['volumes']:
                if volume['creator'] != entry['id']:
                    continue
                observed = volume_identity(self.inspect('volume', volume['name']))
                require(not volume.get('identity') or observed == volume['identity'], 'original volume identity changed during capture')
                if not volume.get('identity'):
                    volume['identity'] = observed
                    self.save()
            require(container_identity(self.inspect('container', entry['id'])) == entry['identity'], 'creator changed during capture')
            entry['capture_complete'] = True
            self.save()
        recorded = [volume for volume in self.state['volumes'] if volume['creator'] == entry['id']]
        require({(volume['name'], volume['destination']) for volume in recorded} == expected
            and len(recorded) == len(expected) and all(volume.get('identity') and volume.get('data') == 'disposable' for volume in recorded), 'original mount coverage incomplete')
        return 'qualified'

    def cleanup(self):
        require(self.state is not None and self.state['version'] == 1, 'creation receipt unavailable; retain unknown resources')
        attempt = {'time': time.time(), 'results': [], 'complete': False}
        self.state['attempts'].append(attempt)
        self.save()
        require(self.state.get('authority') and self.state.get('data') == 'disposable', 'missing original discard authority/data classification')
        def effect(kind, identity, operation):
            result = {'kind': kind, 'identity': identity, 'status': 'pending'}
            attempt['results'].append(result)
            self.save()
            try:
                result['status'] = operation()
            except (Hold, OSError, ValueError, KeyError, subprocess.TimeoutExpired) as error:
                result.update(status='held', reason=str(error) if isinstance(error, Hold) else 'inspection unavailable')
            self.save()
        # Establish coverage for EVERY original creator before any destructive effect.
        # Legacy partial receipts can recover only while their corroborated creator exists.
        for entry in self.state['containers']:
            effect('capture', entry['id'], lambda entry=entry: self.capture_mounts(entry))
        expected = len([key for key in self.state.get('creation_intent', {}) if key in ('mysql', 'postgresql')])
        network = self.state['network']
        allocations = self.state.get('allocations', [])
        uncertain = (expected != len(self.state['containers'])
            or bool(self.state.get('creation_intent') and not network)
            or any(not item.get('id') for item in allocations)
            or {item['id'] for item in allocations if item['kind'] == 'container'} - {entry['id'] for entry in self.state['containers']}
            or any(item['kind'] == 'network' and (not network or item['id'] != network['id']) for item in allocations))
        attempt['creation_uncertain'] = bool(uncertain)
        self.save()
        require(not uncertain and all(item['status'] == 'qualified' for item in attempt['results']),
            'allocation/mount capture incomplete; retain creators and original receipt; recover only corroborated original mounts')
        require({volume['creator'] for volume in self.state['volumes']} <= {entry['id'] for entry in self.state['containers']}, 'volume has no original creator')
        for entry in self.state['containers']:
            def remove_container(entry=entry):
                inventory = self.containers()
                current = next((item for item in inventory if item['Id'] == entry['id']), None)
                if current is None:
                    require(not any(item['Name'] == entry['name'] for item in inventory), 'container recreated under recorded name')
                    return 'absent'
                require(container_identity(current) == entry['identity'], 'container configuration/mounts changed')
                # Another container joining this disposable network is a consumer hold, never shutdown authority.
                owned = {item['id'] for item in self.state['containers']}
                network_id = self.state['network']['id']
                require(not any(item['Id'] not in owned and any(net.get('NetworkID') == network_id or name == self.state['network']['name'] for name, net in item['NetworkSettings']['Networks'].items()) for item in inventory), 'shared/stopped network consumer')
                if current['State']['Running']:
                    self.run('container', 'stop', '--time', '10', entry['id'])
                current = self.inspect('container', entry['id'])
                require(container_identity(current) == entry['identity'] and not current['State']['Running'], 'container changed/restarted before removal')
                inventory = self.containers()
                require(not any(item['Id'] not in owned and self.state['network']['name'] in item['NetworkSettings']['Networks'] for item in inventory), 'new/stopped shared consumer before removal')
                require(container_identity(self.inspect('container', entry['id'])) == entry['identity'], 'container changed immediately before removal')
                self.run('container', 'rm', entry['id'])
                require(not any(item['Id'] == entry['id'] or item['Name'] == entry['name'] for item in self.containers()), 'container removal unverified')
                return 'removed'
            effect('container', entry['id'], remove_container)
        for entry in self.state['volumes']:
            def remove_volume(entry=entry):
                names = self.run('volume', 'ls', '--format', '{{.Name}}').splitlines()
                if entry['name'] not in names:
                    return 'absent'
                require(volume_identity(self.inspect('volume', entry['name'])) == entry['identity'], 'volume recreated/identity changed')
                require(not any(mount['Type'] == 'volume' and mount['Name'] == entry['name'] for item in self.containers() for mount in item['Mounts']), 'volume has current/stopped consumer')
                require(volume_identity(self.inspect('volume', entry['name'])) == entry['identity'], 'volume changed before removal')
                self.run('volume', 'rm', entry['name'])
                require(entry['name'] not in self.run('volume', 'ls', '--format', '{{.Name}}').splitlines(), 'volume removal unverified')
                return 'removed'
            effect('volume', entry['name'], remove_volume)
        network = self.state['network']
        if network:
            def remove_network():
                if network['id'] not in self.run('network', 'ls', '--no-trunc', '--quiet').splitlines():
                    require(network['name'] not in self.run('network', 'ls', '--format', '{{.Name}}').splitlines(), 'network recreated')
                    return 'absent'
                current = self.inspect('network', network['id'])
                require(current['Name'] == network['name'] and current['Created'] == network['created'], 'network identity changed')
                require(not current['Containers'], 'network endpoints remain')
                require(not any(network['name'] in item['NetworkSettings']['Networks'] for item in self.containers()), 'stopped/shared network consumer')
                self.run('network', 'rm', network['id'])
                require(network['id'] not in self.run('network', 'ls', '--no-trunc', '--quiet').splitlines(), 'network removal unverified')
                return 'removed'
            effect('network', network['id'], remove_network)
        attempt['complete'] = all(item['status'] in ('qualified', 'removed', 'absent') for item in attempt['results'])
        self.save()
        require(attempt['complete'], 'cleanup incomplete; resolve exact receipt holds, then rerun cleanup with the same receipt')


def require_absent(path, message):
    try:
        path.lstat()
    except FileNotFoundError:
        return
    raise Hold(message)


def exact_directory_exists(path, message):
    parent = Path(path.anchor)
    for name in path.parts[1:]:
        child = parent / name
        # Path.resolve() can preserve the requested spelling on a case-insensitive filesystem.
        exact = name in os.listdir(parent)
        try:
            identity = child.lstat()
        except FileNotFoundError:
            require(not exact, message)
            return False
        require(exact and stat.S_ISDIR(identity.st_mode) and os.access(child, os.R_OK | os.X_OK), message)
        parent = child
    return True


def retired_creator(worktree):
    checkout = Path(worktree).resolve()
    message = 'expected the exact physical retired checkout path'
    require(str(checkout) == worktree, message)
    require(not exact_directory_exists(checkout, message), 'creator checkout still exists; use PHP for registered checkouts')
    tooling_checkout = Path(__file__).resolve().parent.parent

    def git(cwd, *args):
        return subprocess.check_output(['git', *args], cwd=cwd, timeout=30)

    inventory = git(tooling_checkout, 'worktree', 'list', '--porcelain', '-z')
    registrations = [Path(os.fsdecode(row.split(b'\0', 1)[0][9:])) for row in inventory.split(b'\0\0')
                     if row.startswith(b'worktree ')]
    require(tooling_checkout in registrations, 'use a surviving registered checkout of this repository')
    require(all(path.resolve() != checkout for path in registrations), 'creator checkout is still registered; use PHP')
    safe = registrations[0]
    common = ('rev-parse', '--path-format=absolute', '--git-common-dir')
    require(safe.resolve(strict=True) == safe and git(safe, *common) == git(tooling_checkout, *common)
            and git(safe, 'rev-parse', '--show-toplevel') == os.fsencode(safe) + b'\n',
            'canonical checkout and Git common directory do not match')
    # Check both layout candidates even if one could not normally own this source.
    digest = hashlib.sha256(os.fsencode(safe) + b'\0' + os.fsencode(checkout)).hexdigest()[:12]
    project = 'fight-wt-' + digest
    external = safe.parent / '.worktrees' / safe.name / 'runtime' / project
    for state in (safe / 'var/worktrees' / project, external, safe / '.runs/compose' / project):
        if exact_directory_exists(state, 'runtime locator directory alias or foreign storage refused'):
            require_absent(state / 'locator.json', 'runtime locator exists; use PHP with an exact locator or resolve the mismatch')
    require_absent(external, 'unlocated sibling runtime remains; resolve its ownership first')
    return str(checkout / 'bin/.disposable-database-lifecycle.py')


def private_identity(identity, message):
    require(stat.S_ISREG(identity.st_mode) and stat.S_IMODE(identity.st_mode) == 0o600
            and identity.st_uid == os.getuid() and identity.st_nlink == 1, message)
    return identity.st_dev, identity.st_ino


def read_receipt(path, creator):
    private_identity(path.lstat(), 'receipt must be a regular owned private file')
    state = json.loads(path.read_text())
    require(isinstance(state, dict) and state.get('source') == creator, 'historical receipt has another creator checkout')
    return state


def main():
    os.umask(0o077)
    parser = argparse.ArgumentParser(description=__doc__, allow_abbrev=False)
    parser.add_argument('action', choices=('cleanup',))
    parser.add_argument('--worktree', required=True, action='append')
    parser.add_argument('--receipt', required=True, action='append')
    parser.add_argument('--docker', action='append')
    args = parser.parse_args()
    if len(args.worktree) != 1 or len(args.receipt) != 1 or len(args.docker or []) > 1:
        parser.error('pass each option only once')
    creator = retired_creator(args.worktree[0])
    receipt = args.receipt[0]
    require(receipt.startswith('/') and not receipt.endswith('/'), 'expected an absolute receipt file path')
    path = Path(receipt)
    path = path.parent.resolve(strict=True) / path.name
    read_receipt(path, creator)
    lock_path = path.with_suffix('.lock')
    require(lock_path != path, 'receipt path conflicts with its lock')
    lock_error = 'receipt lock must be a regular owned private file'
    try:
        private_identity(lock_path.lstat(), lock_error)
    except FileNotFoundError:
        pass
    lock = os.open(lock_path, os.O_RDWR | os.O_CREAT | os.O_NOFOLLOW | os.O_NONBLOCK, 0o600)
    try:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            raise Hold('historical receipt already locked') from None
        require(private_identity(os.fstat(lock), lock_error) == private_identity(lock_path.lstat(), lock_error),
                'receipt lock changed')
        state = read_receipt(path, creator)
        Lifecycle((args.docker or ['docker'])[0], path, state).cleanup()
    finally:
        os.close(lock)


if __name__ == '__main__':
    try:
        main()
    except (Hold, OSError, ValueError, KeyError, subprocess.SubprocessError) as error:
        print(str(error) if isinstance(error, Hold) else 'Historical recovery inspection unavailable; retain resources and receipt', file=sys.stderr)
        sys.exit(1)
