"""Reuse a successful local gate only after fresh planning and exact input/evidence checks."""
import hashlib
import json
import os
from pathlib import Path
import platform
import shutil
import stat
import subprocess
import sys
import time

from .build_lock import admission, drain_on_interrupt
from .resources import Hold, query, require, run, stage_private, text, write_private
from .runtime import compose, configuration, container_inventory, guard


def digest(value):
    return hashlib.sha256(json.dumps(value, sort_keys=True).encode()).hexdigest()


def tree(path, exclude=None, seen=None):
    """Hash bytes, modes and resolved symlink contents; reject unreadable/special inputs."""
    exclude = exclude or (lambda value: False)
    seen = set() if seen is None else seen
    if exclude(path):
        return None
    info = path.lstat()
    require(path not in seen, 'Cyclic input link')
    seen = seen | {path}
    mode = stat.S_IMODE(info.st_mode)
    if path.is_symlink():
        try:
            target = path.resolve(strict=True)
        except RuntimeError:
            # Python 3.12 and earlier report symlink loops as RuntimeError, not OSError.
            raise Hold('Cyclic input link') from None
        return digest(['link', mode, os.readlink(path), tree(target, seen=seen)])
    if path.is_dir():
        return digest(['directory', mode, [(child.name, tree(child, exclude, seen))
                      for child in sorted(path.iterdir()) if not exclude(child)]])
    require(stat.S_ISREG(info.st_mode), 'Special input file disables caching')
    return digest(['file', mode, hashlib.sha256(path.read_bytes()).hexdigest()])


def source(root, config):
    excluded = {'.git', '.runs', 'var', '.idea', '.vscode', '.DS_Store', 'graphify-out',
                '__pycache__', '.phpcs-cache', '.phpunit.cache', '.phpunit.result.cache', *config.get('outputs', [])}
    def skip(path):
        relative = path.relative_to(root)
        parts = relative.parts
        if parts and parts[0] in excluded:
            return True
        if relative.as_posix() in config.get('outputs', []):
            return True
        if path.name in ('.DS_Store', '__pycache__'):
            return True
        if relative.as_posix() in ('client/node_modules/.cache', 'client/node_modules/.vite-temp'):
            return True
        if parts and parts[0] == 'planning' and path.is_file() and not path.is_symlink():
            return (path.suffix == '.md' and path.name not in ('CONVENTIONS.md', 'AGENTS.md', 'CLAUDE.md', 'SKILL.md')
                    and not path.name.endswith('_TEMPLATE.md') and not {'agents', 'adr'} & set(parts))
        return False
    require((root / 'vendor/autoload.php').is_file(), 'Installed dependencies are missing')
    # Generated trees may contain tracked entry points: those remain inputs even
    # when untracked reports/cache files are verified as output artifacts.
    tracked_runtime = text(['git', 'ls-files', '-z', '--', 'var', *config.get('outputs', [])], root).split('\0')
    return digest([tree(root, skip), {name: tree(root / name) for name in tracked_runtime if name}])


def container_identities(checkout, project, running):
    containers = [container for container in container_inventory(checkout)
                  if (container['Config'].get('Labels') or {}).get('com.docker.compose.project') == project]
    services = {container['Config']['Labels'].get('com.docker.compose.service', container['Id']): container
                for container in containers}
    for name in running:
        require(name in services and services[name]['State']['Running'], 'Required service is not running: ' + name)
    identities = []
    for container in containers:
        identities.append({key: container[key] for key in ('Id', 'Created', 'Image', 'Config', 'HostConfig', 'Mounts')})
        identities[-1]['StartedAt'] = container['State']['StartedAt']
    return sorted(identities, key=lambda container: container['Id'])


def runtime(root, config):
    command, env, selection = compose(root)
    safe, checkout, project, entry, isolated = selection
    guard(safe, checkout, project)
    running = config.get('running', [])
    identities = container_identities(checkout, project, running)
    model = query([*command, 'config', '--format=json'], checkout, env)
    images = {}
    for name, service in model['services'].items():
        images[name] = query(['docker', 'image', 'inspect', service['image']], checkout)[0]['Id']
    for role in config.get('extra_images', []):
        variable = config.get('extra_image_environment', {}).get(role, '')
        image = os.environ.get(variable) or project + '-' + role
        images[role] = query(['docker', 'image', 'inspect', image], checkout)[0]['Id']
    probes = [run([*command, *probe], checkout, capture=True, env=env)
              for probe in config.get('runtime_probes', [])]
    data = [run([*command, *probe], checkout, capture=True, env=env)
            for probe in config.get('data_probes', [])]
    executable = {}
    for tool in ('python3', 'docker', 'git'):
        path = shutil.which(tool)
        require(path, 'Missing runtime tool: ' + tool)
        executable[tool] = tree(Path(path))
    daemon = query(['docker', 'info', '--format=json'], checkout)
    observation = {'model': model, 'images': images, 'containers': identities,
                   'probes': probes, 'tools': executable, 'python': sys.version, 'os': platform.platform(),
                   'daemon': [daemon['ID'], daemon['ServerVersion'], daemon['KernelVersion']],
                   'environment': dict(os.environ)}
    # Compose exec resolves services by name; a probe can hit a replacement container.
    require(identities == container_identities(checkout, project, running), 'Runtime changed during evidence collection')
    return digest(observation), digest({**observation, 'probes': probes + data})


def artifacts(root, config):
    return {value: tree(root / value) for value in config.get('outputs', [])}


def main(root):
    # Remove shell bookkeeping and the per-call transport identifier from the
    # executed environment as well as its fingerprint; all remaining values count.
    for key in ('_', 'SHLVL', 'OLDPWD', 'CODEX_TOOL_CALL_ID'):
        os.environ.pop(key, None)
    config = configuration(root)
    require(all(arg in ['--force', *config.get('build_options', [])] for arg in sys.argv[1:]),
            'Usage: ./bin/build [--force]')
    cache = root / 'var/build.json'
    with admission(root) as lock_fd, drain_on_interrupt() as checkpoint:
        force = '--force' in sys.argv[1:]
        if force:
            cache.unlink(missing_ok=True)
        # Planning failures preserve the old application success but fail this invocation.
        planning = tree(root / 'planning')
        run([root / 'bin/planning-check'], root)
        checkpoint()
        require(planning == tree(root / 'planning'), 'Planning changed during validation')
        reason = 'Explicit --force' if force else 'No qualifying successful receipt'
        if not force and cache.is_file():
            check = 'cache pointer and original receipt'
            try:
                pointer = json.loads(cache.read_text())
                require(isinstance(pointer, dict) and isinstance(pointer.get('receipt'), str), 'Invalid cache pointer')
                receipt = root / pointer['receipt']
                require(receipt.resolve().is_relative_to(root / '.runs/build'), 'Invalid receipt path')
                evidence = json.loads(receipt.read_text())
                require(isinstance(evidence, dict) and pointer['schema'] == 1 and evidence['exit'] == 0
                        and evidence.get('verification_exit', 0) == 0, 'Invalid original receipt')
                require(pointer['receipt_sha256'] == tree(receipt), 'Original receipt changed')
                # Check ownership and the running services before reading mutable source trees.
                check = 'runtime fingerprint'
                _, runtime_fingerprint = runtime(root, config)
                check = 'source fingerprint'
                source_fingerprint = source(root, config)
                require(evidence['source'] == source_fingerprint, 'Source/dependencies/instructions changed')
                check = 'runtime fingerprint'
                require(evidence['runtime'] == runtime_fingerprint, 'Runtime/environment/database changed')
                check = 'generated artifacts and original log'
                require(evidence['outputs'] == artifacts(root, config), 'Generated artifacts changed or missing')
                require(evidence['log_sha256'] == tree(receipt.parent / 'build.log'), 'Original evidence changed')
                check = 'input stability during reuse'
                require(source_fingerprint == source(root, config) and runtime_fingerprint == runtime(root, config)[1],
                        'Inputs changed during reuse checks')
                require(planning == tree(root / 'planning'), 'Planning changed during reuse checks')
                checkpoint()
                print('Planning validated freshly. Application gate reused: ' + str(receipt), flush=True)
                return 0
            except (Hold, OSError, ValueError, KeyError, subprocess.TimeoutExpired) as error:
                # Qualification errors can include private paths or runtime arguments.
                reason = f'Cache qualification failed: {check} ({type(error).__name__})'
        checkpoint()
        cache.unlink(missing_ok=True)
        print('Build cache miss: ' + reason, flush=True)
        prepare = config.get('build_prepare', [])
        if prepare:
            status = subprocess.run(prepare, cwd=root, timeout=1800, start_new_session=True,
                                    pass_fds=(lock_fd,)).returncode
            checkpoint()
            require(status == 0, 'Build preparation failed (exit ' + str(status) + ')')
        # Preparation can change both installed inputs and the runtime. Snapshot them only now.
        source_fingerprint = runtime_configuration_fingerprint = verification_error = None
        fingerprint_input = 'source'
        try:
            source_fingerprint = source(root, config)
            fingerprint_input = 'runtime'
            runtime_configuration_fingerprint, _ = runtime(root, config)
        except (Hold, OSError, ValueError, KeyError, subprocess.TimeoutExpired) as error:
            # Runtime exceptions can include private configuration or probe arguments.
            verification_error = f'Initial {fingerprint_input} fingerprint failed ({type(error).__name__})'
            print('Build verification incomplete: ' + verification_error + '; executing full gate',
                  file=sys.stderr, flush=True)
        checkpoint()
        run_dir = root / '.runs/build' / (time.strftime('%Y%m%dT%H%M%SZ', time.gmtime()) + '-' + str(os.getpid()))
        run_dir.mkdir(parents=True, exist_ok=False)
        started = time.time()
        receipt = {'schema': 1, 'command': config['gate'], 'started': started, 'exit': None, 'cache_miss': reason}
        if verification_error is not None:
            receipt['verification_error'] = verification_error
        write_private(run_dir / 'receipt.json', json.dumps(receipt, indent=2) + '\n')
        with (run_dir / 'build.log').open('w') as log:
            process = subprocess.Popen(config['gate'], cwd=root, stdout=subprocess.PIPE,
                                       stderr=subprocess.STDOUT, start_new_session=True, pass_fds=(lock_fd,))
            for line in iter(process.stdout.readline, b''):
                sys.stdout.buffer.write(line)
                sys.stdout.buffer.flush()
                log.write(line.decode(errors='replace'))
                log.flush()
            status = process.wait()
        checkpoint()
        receipt.update(exit=status, finished=time.time())
        cacheable = status == 0 and source_fingerprint is not None and runtime_configuration_fingerprint is not None
        if cacheable:
            try:
                require(source_fingerprint == source(root, config), 'Build inputs changed during execution; no cache published')
                require(planning == tree(root / 'planning'), 'Planning changed during execution; no cache published')
                outputs = artifacts(root, config)
                log_sha256 = tree(run_dir / 'build.log')
                final_configuration, final_runtime = runtime(root, config)
                require(runtime_configuration_fingerprint == final_configuration,
                        'Runtime changed during execution; no cache published')
                # Owned fixture databases may intentionally change during tests; retain their final state.
                receipt.update(source=source_fingerprint, runtime=final_runtime, outputs=outputs, log_sha256=log_sha256)
            except (Hold, OSError, ValueError, KeyError) as error:
                receipt['verification_error'] = str(error)
                print('Build verification incomplete: ' + str(error), file=sys.stderr, flush=True)
                cacheable = False
        checkpoint()
        verification_status = status or (1 if 'verification_error' in receipt else 0)
        receipt['verification_exit'] = verification_status
        receipt['cacheable'] = cacheable
        receipt_path = run_dir / 'receipt.json'
        with stage_private(receipt_path, json.dumps(receipt, indent=2) + '\n') as staged_receipt:
            if cacheable:
                # The pointer cannot qualify until the final rename replaces the pending receipt.
                write_private(cache, json.dumps({'schema': 1, 'receipt': str(receipt_path.relative_to(root)),
                                                 'receipt_sha256': tree(staged_receipt)}) + '\n')
        print('Build receipt: ' + str(receipt_path), flush=True)
        return verification_status


if __name__ == '__main__':
    try:
        sys.exit(main(Path.cwd().resolve()))
    except (Hold, OSError, ValueError, KeyError, subprocess.SubprocessError) as error:
        print('Build incomplete: ' + str(error), file=sys.stderr)
        sys.exit(1)
