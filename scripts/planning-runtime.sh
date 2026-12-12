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
set -- -n "scripts/$entry" "$@"
if php -n -r "$probe" >/dev/null 2>&1; then
    exec php "$@"
fi
if [ "$entry" = planning-check.php ] && [ "$build_host" = yes ]; then
    # Build may have started with the prepared pin, which is not on PATH.
    exec ./bin/host-php --local-tooling scripts/planning-check.php
fi

setup_hint() {
    printf '%s\n' 'No compatible planning runtime for this checkout. Use PHP CLI 8.5+ with proc_open and proc_close,' \
        "or explicitly prepare the local PHP image: ./bin/up --worktree \"\$(pwd -P)\" --build-only" >&2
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
service_admin=/app/.git
service_common=/app/.git
mount_count=1
if [ "$admin" != "$common" ]; then
    service_admin=$admin
    service_common=$common
    mount_count=2
fi

# A service's existing source permissions are not changed for a planning command.
if containers=$(docker ps --no-trunc --filter status=running \
    --filter label=com.docker.compose.service=php --filter "label=io.fight.checkout=$root" \
    --format '{{.ID}}' 2>/dev/null); then
    for container in $containers; do
        mounts=$(docker inspect --format '{{len .Mounts}}' "$container" 2>/dev/null) || continue
        [ "$mounts" = "$mount_count" ] || continue
        source=$(docker inspect --format '{{range .Mounts}}{{if and (eq .Type "bind") (eq .Destination "/app")}}{{.Source}}:{{.RW}}{{end}}{{end}}' "$container" 2>/dev/null) || continue
        case "$source" in
            "$root:true") ;;
            "$root:false") [ "$writing" = no ] || continue ;;
            *) continue ;;
        esac
        if [ "$mount_count" = 2 ]; then
            metadata=$(docker inspect --format '{{range .Mounts}}{{if and (eq .Type "bind") (ne .Destination "/app") (not .RW)}}{{.Source}}:{{.Destination}}{{end}}{{end}}' "$container" 2>/dev/null) || continue
            [ "$metadata" = "$common:$common" ] || continue
        fi
        if docker exec --workdir /app "$container" sh -ec "$qualify" \
            planning-runtime "$writing" "$service_admin" "$service_common" "$probe" "scripts/$entry" >/dev/null 2>&1; then
            exec docker exec --workdir /app "$container" sh -ec '
                unset GIT_DIR GIT_WORK_TREE GIT_COMMON_DIR GIT_INDEX_FILE GIT_PREFIX
                exec php "$@"
            ' planning-runtime "$@"
        fi
    done
fi

# Match the isolated project image reserved by bin/up, without invoking its Python setup.
project=fight-common
if [ "$admin" != "$common" ]; then
    if command -v sha256sum >/dev/null 2>&1; then
        hash=$(printf '%s\0%s' "${common%/*}" "$root" | sha256sum)
    elif command -v shasum >/dev/null 2>&1; then
        hash=$(printf '%s\0%s' "${common%/*}" "$root" | shasum -a 256)
    else
        setup_hint
        exit 1
    fi
    project=fight-wt-$(printf '%.12s' "$hash")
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
