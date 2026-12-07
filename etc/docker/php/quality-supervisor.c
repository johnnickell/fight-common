#define _GNU_SOURCE
#include <errno.h>
#include <ftw.h>
#include <signal.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/prctl.h>
#include <sys/wait.h>
#include <unistd.h>

static int remove_entry(const char *path, const struct stat *info, int type, struct FTW *walk)
{
    (void)info;
    (void)type;
    (void)walk;
    return remove(path);
}

/* No other thread reaps these children: their PIDs cannot be reused while we signal them. */
static void drain_children(int *result)
{
    for (;;) {
        pid_t child = waitpid(-1, NULL, WNOHANG);
        if (child > 0 || (child == -1 && errno == EINTR)) {
            continue;
        }
        if (child == -1 && errno == ECHILD) {
            return;
        }
        if (*result == 0) {
            fputs("[quality] Command exited with live descendants\n", stderr);
            *result = 125;
        }

        /* Orphans are adopted here even after setsid(). Rescan after killing parents. */
        FILE *children = fopen("/proc/thread-self/children", "r");
        if (children != NULL) {
            int pid;
            while (fscanf(children, "%d", &pid) == 1) {
                kill(pid, SIGKILL);
            }
            fclose(children);
        }
        usleep(10000);
    }
}

static int supervise(char **command, unsigned int seconds, const sigset_t *signals)
{
    pid_t worker = fork();
    if (worker == -1) {
        perror("[quality] fork");
        return 125;
    }
    if (worker == 0) {
        sigprocmask(SIG_UNBLOCK, signals, NULL);
        execvp(command[0], command);
        perror(command[0]);
        _exit(125);
    }

    alarm(seconds);
    for (;;) {
        int received = sigwaitinfo(signals, NULL);
        if (received == -1 && errno == EINTR) {
            continue;
        }
        if (received == -1) {
            perror("[quality] sigwaitinfo");
            return 125;
        }
        if (received == SIGALRM) {
            fprintf(stderr, "[quality] Command timed out after %u seconds\n", seconds);
            return 124;
        }
        if (received != SIGCHLD) {
            return 128 + received;
        }

        int status;
        pid_t child;
        while ((child = waitpid(-1, &status, WNOHANG)) > 0) {
            if (child == worker) {
                return WIFEXITED(status) ? WEXITSTATUS(status) : 128 + WTERMSIG(status);
            }
        }
    }
}

int main(int argc, char **argv)
{
    char *end;
    long seconds = argc >= 3 ? strtol(argv[1], &end, 10) : -1;
    if (seconds < 0 || seconds > 86400 || end == argv[1] || *end != '\0') {
        return 2;
    }

    int command = 2;
    const char *completion = NULL;
    if (strcmp(argv[command], "--complete") == 0) {
        if (argc < 5) {
            return 2;
        }
        completion = argv[3];
        command = 4;
    }

    sigset_t signals;
    const int watched[] = {SIGHUP, SIGINT, SIGTERM, SIGALRM, SIGCHLD};
    sigemptyset(&signals);
    for (size_t index = 0; index < sizeof watched / sizeof watched[0]; index++) {
        sigaddset(&signals, watched[index]);
    }
    if (sigprocmask(SIG_BLOCK, &signals, NULL) == -1 ||
        prctl(PR_SET_CHILD_SUBREAPER, 1, 0, 0, 0) == -1 ||
        access("/proc/thread-self/children", R_OK) == -1) {
        perror("[quality] Cannot establish child ownership");
        return 125;
    }
    /* Background shell jobs may inherit ignored SIGINT. */
    for (size_t index = 0; index < sizeof watched / sizeof watched[0]; index++) {
        signal(watched[index], SIG_DFL);
    }

    char *scratch = NULL;
    if (seconds == 0) {
        const char *temp = getenv("TMPDIR");
        if (asprintf(&scratch, "%s/fight-quality.XXXXXX", temp && *temp ? temp : "/tmp") == -1 ||
            mkdtemp(scratch) == NULL) {
            perror("[quality] Cannot create lane scratch");
            return 125;
        }
    }

    int result = 125;
    if (scratch == NULL || setenv("TMPDIR", scratch, 1) == 0) {
        result = supervise(argv + command, (unsigned int)seconds, &signals);
        drain_children(&result);
    } else {
        perror("[quality] Cannot set lane scratch");
    }
    alarm(0);
    if (scratch != NULL && nftw(scratch, remove_entry, 16, FTW_DEPTH | FTW_PHYS | FTW_MOUNT) == -1) {
        perror("[quality] Cannot remove lane scratch");
        if (result == 0) {
            result = 125;
        }
    }
    free(scratch);
    if (completion != NULL && unlink(completion) == -1) {
        perror("[quality] Cannot clear Docker work hold");
        return 125;
    }
    return result;
}
