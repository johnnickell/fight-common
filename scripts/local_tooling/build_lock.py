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


def docker_phase(root, name, command, *, env=None, container_completion=False, timeout=None):
    # Arm only at dispatch. A client exit or transport error is not proof that Docker work stopped.
    marker = root / PENDING
    with marker.open('x') as pending:
        pending.write(name + '\n')
    try:
        client = subprocess.Popen(command, cwd=root, env=env, start_new_session=True)
    except OSError:
        marker.unlink()  # exec failed: no client could submit work.
        raise
    try:
        status = client.wait(timeout=timeout)
    except subprocess.TimeoutExpired:
        client.kill()
        client.wait()
        raise  # The daemon may still be working.
    if status == 0:
        if not container_completion:
            marker.unlink()
        require(not marker.exists(), 'Missing Docker completion; see var/build.pending')
    return exit_status(status)


def exit_status(status):
    return status if status >= 0 else 128 - status


def main(arguments):
    action, *rest = arguments
    root = Path.cwd()
    if action == 'quality':
        if rest not in ([], ['--serial']):
            print('Usage: ./bin/quality [--serial] (run from the desired checkout)', file=sys.stderr)
            return 2
        with admission(root) as lock_fd, drain_on_interrupt() as checkpoint:
            status = subprocess.run(['./bin/runtime', '--build-phase', 'quality', 'docker', 'compose',
                                     'exec', '-T', 'php', 'php', 'scripts/quality.php', *rest],
                                    start_new_session=True, pass_fds=(lock_fd,)).returncode
            checkpoint()
            return exit_status(status)
    # Private call from bin/docs after resolving the image name.
    require(action == 'docs-image' and rest, 'Invalid build phase')
    return docker_phase(root, action, rest)


if __name__ == '__main__':
    try:
        sys.exit(main(sys.argv[1:]))
    except (Hold, OSError, subprocess.SubprocessError) as error:
        print('Build incomplete: ' + str(error), file=sys.stderr)
        sys.exit(1)
