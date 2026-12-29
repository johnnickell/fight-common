# Sourced by the planning wrappers after parsing their arguments.
entry=$1
shift
CDPATH= cd -P "$script_dir/.."
root=$PWD
# Run against this script's checkout, not a caller's alternate Git index or worktree.
unset GIT_DIR GIT_WORK_TREE GIT_COMMON_DIR GIT_INDEX_FILE GIT_PREFIX
if ! top=$(git rev-parse --show-toplevel 2>/dev/null) || [ "$top" != "$root" ]; then
    printf 'Planning requires Git and the exact checkout containing bin/%s.\n' "${entry%.php}" >&2
    exit 1
fi
common=$(git rev-parse --path-format=absolute --git-common-dir)
admin=$(git rev-parse --absolute-git-dir)
probe='exit(PHP_VERSION_ID >= 80500 && PHP_SAPI === "cli" && function_exists("proc_open") && function_exists("proc_close") ? 0 : 1);'
if php -n -r "$probe" >/dev/null 2>&1; then
    exec php -n -f "scripts/$entry" -- "$@"
fi
if php -r "$probe" >/dev/null 2>&1; then
    exec php -f "scripts/$entry" -- "$@"
fi
set -- -n -f "scripts/$entry" -- "$@"

setup_hint() {
    printf '%s\n' 'No compatible planning runtime for this checkout. Use PHP CLI 8.5+ with proc_open and proc_close,' \
        'or start the selected managed stack with fight-project.' \
        'With compatible host PHP, prepare a standalone image with ./bin/up --worktree SELECTOR --build-only.' >&2
}

# Verify mount access with the very user, cwd and Git metadata used for dispatch.
qualify='
    unset GIT_DIR GIT_WORK_TREE GIT_COMMON_DIR GIT_INDEX_FILE GIT_PREFIX
    writing=$1 expected_admin=$2 expected_common=$3 php_probe=$4 entry=$5
    test -r "$entry" && test -r planning && test -x planning &&
    test "$(git -c safe.directory="$PWD" rev-parse --show-toplevel)" = "$PWD" &&
    test "$(git -c safe.directory="$PWD" rev-parse --absolute-git-dir)" = "$expected_admin" &&
    test "$(git -c safe.directory="$PWD" rev-parse --path-format=absolute --git-common-dir)" = "$expected_common" &&
    test -r "$expected_admin/HEAD" && test -r "$expected_common/config" &&
    { test "$writing" = no || test -w planning; } && php -n -r "$php_probe"
'
# Match the image and service reserved for this checkout by either lifecycle.
project=fight-common
primary=${common%/*}
output="$root/var"
sibling_output=no
service_admin=/app/.git
service_common=/app/.git
metadata=
if [ "$admin" != "$common" ]; then
    if command -v sha256sum >/dev/null 2>&1; then
        hash=$(printf '%s\0%s' "$primary" "$root" | sha256sum)
    elif command -v shasum >/dev/null 2>&1; then
        hash=$(printf '%s\0%s' "$primary" "$root" | shasum -a 256)
    else
        setup_hint
        exit 1
    fi
    project=fight-wt-$(printf '%.12s' "$hash")
    workspace="${primary%/*}/.worktrees/${primary##*/}"
    legacy="$primary/var/worktrees/$project"
    output="$legacy/output"
    if [ "${root%/*}" = "$workspace/source" ] && [ ! -e "$legacy" ] && [ ! -e "$primary/.runs/compose/$project" ]; then
        output="$workspace/runtime/$project/output"
        sibling_output=yes
    fi
    service_admin=$admin
    service_common=$common
    metadata="bind:$common:$common:false"
fi

service_mounts() {
    mount_count=1
    if [ "$1" = managed ]; then
        mount_count=5
    elif [ "$sibling_output" = yes ]; then
        mount_count=4
    elif [ -n "$metadata" ]; then
        mount_count=2
    fi
    {
        printf '%s\n' "$mount_count" "bind:/app:$root:$2"
        if [ "$1" = managed ]; then
            printf '%s\n' "bind:$common:$common:false" "bind:/app/.git:$root/.git:false"
        elif [ -n "$metadata" ]; then
            printf '%s\n' "$metadata"
        fi
        if [ "$1" = managed ] || [ "$sibling_output" = yes ]; then
            printf '%s\n' "bind:/app/var/cache/composer:$output/cache/composer:true" \
                "bind:/app/var/reports:$output/reports:true"
        fi
    } | LC_ALL=C sort
}

# Accept only the standalone mounts or the exact managed metadata and output mounts.
if containers=$(docker ps --no-trunc --filter status=running \
    --filter "label=com.docker.compose.project=$project" \
    --filter "label=com.docker.compose.project.working_dir=$root" \
    --filter label=com.docker.compose.service=php --format '{{.ID}}' 2>/dev/null); then
    for container in $containers; do
        mounts=$(docker inspect --format '{{len .Mounts}}{{range .Mounts}}{{printf "\n%s:%s:%s:%t" .Type .Destination .Source .RW}}{{end}}' \
            "$container" 2>/dev/null) || continue
        mounts=$(printf '%s\n' "$mounts" | LC_ALL=C sort)
        case "$mounts" in
            "$(service_mounts standalone true)"|"$(service_mounts managed true)") ;;
            "$(service_mounts standalone false)"|"$(service_mounts managed false)") [ "$writing" = no ] || continue ;;
            *) continue ;;
        esac
        if docker exec --workdir /app "$container" sh -ec "$qualify" \
            planning-runtime "$writing" "$service_admin" "$service_common" "$probe" "scripts/$entry" >/dev/null 2>&1; then
            exec docker exec --workdir /app "$container" sh -ec '
                unset GIT_DIR GIT_WORK_TREE GIT_COMMON_DIR GIT_INDEX_FILE GIT_PREFIX
                exec php "$@"
            ' planning-runtime "$@"
        fi
    done
fi

if ! image=$(docker image inspect --format '{{.Id}}' "$project-php:latest" 2>/dev/null) || [ -z "$image" ]; then
    setup_hint
    exit 1
fi
# Docker parses --mount as CSV: quote the whole key=value field and double embedded quotes.
mount_field() (
    field=$1
    printf '"'
    while [ "${field#*\"}" != "$field" ]; do
        printf '%s""' "${field%%\"*}"
        field=${field#*\"}
    done
    printf '%s"' "$field"
)
bind_mount() {
    printf 'type=bind,%s,%s%s' "$(mount_field "source=$1")" "$(mount_field "target=$1")" "$2"
}

readonly=
if [ "$writing" = no ]; then readonly=,readonly; fi
set -- --mount "$(bind_mount "$root" "$readonly")" "$image" -ec "if $qualify
then
    shift 5
    exec php \"\$@\"
fi
echo 'Prepared PHP image cannot access the exact checkout in the requested mode or lacks compatible PHP.' >&2
printf '%s\\n' 'Use PHP CLI 8.5+ or check the bind permissions and rebuild the selected image with bin/up --build-only.' >&2
exit 1
" planning-runtime "$writing" "$admin" "$common" "$probe" "scripts/$entry" "$@"
case "$common" in
    "$root"/*) ;;
    *) set -- --mount "$(bind_mount "$common" ,readonly)" "$@" ;;
esac
exec docker run --rm --pull=never --network=none --read-only --cap-drop=ALL \
    --security-opt=no-new-privileges --user "$(id -u):$(id -g)" --workdir "$root" --env HOME=/tmp \
    --entrypoint sh "$@"
