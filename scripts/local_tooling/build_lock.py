"""Checkout admission for build and quality, including detached Docker writers."""
from contextlib import contextmanager
import fcntl
from pathlib import Path
import signal
import subprocess
import sys

from .resources import Hold, require


PENDING = Path('var/build.pending')


@contextmanager
def admission(root):
    (root / 'var').mkdir(parents=True, exist_ok=True)
    with (root / 'var/build.lock').open('a') as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            raise Hold('Another build or quality command owns this checkout; retry once it exits') from None
        require(not (root / PENDING).exists(),
                'Previous Docker work may still own this checkout; see var/build.pending and Local Tooling')
        yield lock.fileno()


@contextmanager
def drain_on_interrupt():
    interrupted = False

    def request_stop(signum, frame):
        nonlocal interrupted
        interrupted = True

    def checkpoint():
        require(not interrupted, 'Interrupted; the current build step has returned')

    previous = {sig: signal.signal(sig, request_stop) for sig in (signal.SIGINT, signal.SIGHUP, signal.SIGTERM)}
    try:
        yield checkpoint
    finally:
        for sig, handler in previous.items():
            signal.signal(sig, handler)


def quality(arguments):
    return phase('php', 'quality', ['php', 'scripts/quality.php', *arguments])


def phase(location, name, command):
    # A Docker exit or transport error is not proof that its command exited.
    with PENDING.open('x') as pending:
        pending.write(name + '\n')
    if location == 'php':
        command = ['./bin/exec', 'quality-supervisor', '0', '--complete', str(PENDING), *command]
    status = subprocess.run(command, start_new_session=True).returncode
    if location == 'host' and status == 0:
        PENDING.unlink()
    if status == 0:
        require(not PENDING.exists(), 'Missing Docker completion; see var/build.pending')
    return status if status >= 0 else 128 - status


def main(arguments):
    action, *rest = arguments
    if action == 'quality':
        with admission(Path.cwd()), drain_on_interrupt() as checkpoint:
            status = quality(rest)
            checkpoint()
            return status
    # Private calls from the admitted .build-prepare and .build-full scripts.
    location, name, *command = rest
    require(action == 'phase' and location in ('host', 'php', 'docs') and command, 'Invalid build phase')
    return phase(location, name, command)


if __name__ == '__main__':
    try:
        sys.exit(main(sys.argv[1:]))
    except (Hold, OSError, subprocess.SubprocessError) as error:
        print('Build incomplete: ' + str(error), file=sys.stderr)
        sys.exit(1)
