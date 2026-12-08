#!/bin/sh

set -eu
IFS='
	'

if [ -z "${PKG_ROOT_DIR:-}" ]; then
    echo "err: ${0##*/} cannot be invoked directly" >&2
    exit 1
fi

_conf_root="${CONF_ROOT:-/root/Desktop/config}"
_skip_fetch=0

init_unload_webui() {
    echo "  -> Unloading webui..."
    docker compose -f "${PKG_SHARE_DIR}/compose.yml" down
    sleep 2
}

init_load_webui() {
    echo "  -> Loading webui..."
    docker compose -f "${PKG_SHARE_DIR}/compose.yml" up -d
    sleep 2
}

init_daemon_docker() {
    echo "  -> Enabling docker daemon..."
    if ! systemctl enable --now docker.service; then
        echo "==> ERROR: Failed to start daemon. Is docker installed?" >&2
        exit 1
    fi
}

init_daemon_einard() {
    echo "  -> Enabling einar daemon..."
    if ! systemctl enable --now einard.service; then
        echo "==> ERROR: Failed to start daemon. Is einar2-utils installed?" >&2
        exit 1
    fi
}

init_daemon_reload() {
    echo "  -> Reloading available daemons..."
    systemctl daemon-reload
}

init_daemon() {
    echo "==> Setting up persistent daemons..."
    init_daemon_reload
    init_daemon_docker
    init_daemon_einard
}

init_update_utils_fetch() {
    echo "  -> Fetching tarball from upstream..."
    if ! curl -fsSL "${UPSTREAM_UTILS_URL}" --output "${LOCAL}/${UTILS_TARBALL}"; then
        echo "==> ERROR: Failed to fetch ${UTILS_TARBALL}. Is the server reachable?" >&2
        exit 1
    fi
}

init_update_utils() {
    echo "==> Updating einar2-utils..."
    mkdir -p "${LOCAL}"
    [ "$_skip_fetch" -eq 1 ] || init_update_utils_fetch
    echo "  -> Installing utilities on system..."
    tar -xzf "${LOCAL}/${UTILS_TARBALL}" -C /
    init_daemon_reload
    init_daemon_einard
}

init_update_image_fetch() {
    echo "  -> Fetching tarball from upstream..."
    if ! curl -fsSL "${UPSTREAM_IMAGE_URL}" --output "${LOCAL}/${IMAGE_TARBALL}"; then
        echo "==> ERROR: Failed to fetch ${IMAGE_TARBALL}. Is the server reachable?" >&2
        exit 1
    fi
}

init_update_image() {
    echo "==> Updating einar2 image..."
    mkdir -p "${LOCAL}"
    [ "$_skip_fetch" -eq 1 ] || init_update_image_fetch
    init_unload_webui
    echo "  -> Installing image on system..."
    docker load < "${LOCAL}/${IMAGE_TARBALL}"
    init_load_webui
}

init_update_all() {
    init_update_utils
    init_update_image
}

init_update() {
    _skip_fetch=0

    case "${1:-}" in
        -L)
            _skip_fetch=1
            shift
            ;;
        -U)
            UPSTREAM="https://github.com/tvillega/einar2/releases/latest/download"
            UPSTREAM_UTILS_URL="${UPSTREAM}/${UTILS_TARBALL}"
            UPSTREAM_IMAGE_URL="${UPSTREAM}/${IMAGE_TARBALL}"
            shift
            ;;
    esac

    case "${1:-}" in
        utils)
            init_update_utils
            ;;
        image)
            init_update_image
            ;;
        all)
            init_update_all
            ;;
        *)
            printf '%s\n' "usage: update [-L|-U] utils|image|all" >&2
            return 1
            ;;
    esac
}

init_backup_copy() {
    [ -d "$_conf_root" ] || return 0

    for _f in webui.json einar2.conf einard.conf; do
        case "$1" in
            save) _src="$PKG_ETC_DIR/$_f"; _dst="$_conf_root/$_f.bak" ;;
            load) _src="$_conf_root/$_f.bak"; _dst="$PKG_ETC_DIR/$_f" ;;
        esac
        if [ -f "$_src" ]; then
            rm -f "$_dst" 2>/dev/null || true
            cp "$_src" "$_dst" 2>/dev/null || printf '%s\n' "couldn't copy $_src to $_dst" >&2
        fi
    done
    return 0
}

init_backup() {
    case "${1:-}" in
        save|load)
            init_backup_copy "$1"
            ;;
        *)
            printf '%s\n' "usage: backup save|load" >&2
            return 1
            ;;
    esac
}

init_manifest_check() {
    _manifest="${PKG_SHARE_DIR}/files.list"
    _notes="${PKG_SHARE_DIR}/notes"
    _hook_awk="${PKG_LIB_DIR}/lina-manifest.awk"

    if [ ! -f "$_hook_awk" ]; then
        printf '%s\n' "err: missing manifest hook $_hook_awk" >&2
        return 1
    fi

    awk -v mode="check" \
        -v manifest_path="$_manifest" \
        -v notes_path="$_notes" \
        -f "$_hook_awk"
}

init_manifest_enforce() {
    _manifest="${PKG_SHARE_DIR}/files.list"
    _notes="${PKG_SHARE_DIR}/notes"
    _hook_awk="${PKG_LIB_DIR}/lina-manifest.awk"

    if [ ! -f "$_hook_awk" ]; then
        printf '%s\n' "err: missing manifest hook $_hook_awk" >&2
        return 1
    fi

    awk -v mode="enforce" \
        -v manifest_path="$_manifest" \
        -v notes_path="$_notes" \
        -f "$_hook_awk"
}

init_manifest_reverse() {
    _manifest="${PKG_SHARE_DIR}/files.list"
    _notes="${PKG_SHARE_DIR}/notes"
    _hook_awk="${PKG_LIB_DIR}/lina-manifest.awk"

    if [ ! -f "$_hook_awk" ]; then
        printf '%s\n' "err: missing manifest hook $_hook_awk" >&2
        return 1
    fi

    awk -v mode="reverse" \
        -v manifest_path="$_manifest" \
        -v notes_path="$_notes" \
        -f "$_hook_awk"
}

init_manifest() {
    case "${1:-}" in
        check)
            init_manifest_check
            ;;
        enforce)
            init_manifest_enforce
            ;;
        reverse)
            init_manifest_reverse
            ;;
        *)
            printf '%s\n' "usage: manifest check|enforce|reverse" >&2
            return 1
            ;;
    esac
}

if [ -z "${1-}" ]; then
    "$PKG_LIB_DIR/einar2-help.sh" init
    exit 0
fi

while [ "${1-}" != "--" ] && [ -n "${1-}" ]; do
    case "$1" in
        update)
            shift
            init_update "$@"
            exit $?
            ;;
        backup)
            shift
            init_backup "$@"
            exit $?
            ;;
        manifest)
            shift
            init_manifest "$@"
            exit $?
            ;;
        *)
            "$PKG_LIB_DIR/einar2-help.sh" init
            exit 0
            ;;
    esac
done

if [ "${1-}" = '--' ]; then
    shift
fi
