#!/bin/sh

set -eu
IFS='
	'

if [ -z "${PKG_ROOT_DIR:-}" ]; then
    echo "err: ${0##*/} cannot be invoked directly" >&2
    exit 1
fi

_conf_root="${CONF_ROOT:-/root/Desktop/config}"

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

init_utils() {
    echo "==> Updating einar2-utils..."
    echo "  -> Fetching tarball from upstream..."
    curl ${UPSTREAM_UTILS_URL} --output "${LOCAL}/${UTILS_TARBALL}"
    if [ "$?" -ne 0 ]; then
        echo "==> ERROR: Failed to fetch. Did you setup the server?"
        exit 1
    fi
    echo "  -> Installing utilities on system..."
    tar -xzf "${LOCAL}/${UTILS_TARBALL}" -C /
}

init_image() {
    echo "==> Updating einar2 image..."
    echo "  -> Fetching tarball from upstream..."
    curl "${UPSTREAM_IMAGE_URL}" --output "${LOCAL}/${IMAGE_TARBALL}"
    if [ "$?" -ne 0 ]; then
        echo "==> ERROR: Failed to fetch. Did you setup the server?"
        exit 1
    fi
    init_unload_webui
    echo "  -> Installing image on system..."
    docker load < "${LOCAL}/${IMAGE_TARBALL}"
    init_load_webui
}

init_daemon_docker() {
    echo "  -> Enabling docker daemon..."
    systemctl enable --now docker.service
    if [ "$?" -ne 0 ]; then
        echo "==> ERROR: Failed to start daemon. Is docker installed?"
        exit 1
    fi
}

init_daemon_einard() {
    echo "  -> Enabling einar daemon..."
    systemctl enable --now einard.service
    if [ "$?" -ne 0 ]; then
        echo "==> ERROR: Failed to start daemon. Is einar2-utils installed?"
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

init_update() {
    init_utils
    init_daemon_reload
    init_daemon_einard
    init_image
}

init_backup_copy() {
    [ -d "$_conf_root" ] || return 0

    for _f in webui.json einar2.conf einard.conf; do
        case "$1" in
            save) _src="$PKG_ETC_DIR/$_f"; _dst="$_conf_root/$_f.bak" ;;
            load) _src="$_conf_root/$_f.bak"; _dst="$PKG_ETC_DIR/$_f" ;;
        esac
        if [ -f "$_src" ]; then
            rm -f "$_dst" 2>/dev/null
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
            return 0
            ;;
    esac
}

init_manifest() {
    MANIFEST="${PKG_SHARE_DIR}/files.list"
    HOOK_AWK="${PKG_LIB_DIR}/lina-manifest.awk"
    NOTES_FILE="${PKG_SHARE_DIR}/notes"
    awk -v manifest_path="$MANIFEST" -v notes_path="$NOTES_FILE" -f "$HOOK_AWK"
}

[ -z "${1-}" ] && exit 0

while [ "${1-}" != "--" ] && [ -n "${1-}" ]; do
    case "$1" in
        update)
            shift
            init_update "$@"
            exit 0
            ;;
        utils)
            shift
            init_utils "$@"
            exit 0
            ;;
        image)
            shift
            init_image "$@"
            exit 0
            ;;
        backup)
            shift
            init_backup "$@"
            exit 0
            ;;
        manifest)
            shift
            init_manifest "$@"
            exit 0
            ;;
        *)
            "$PKG_LIB_DIR/einar2-help.sh" init
            exit 0
            ;;
    esac
    shift
done

if [ "${1-}" = '--' ]; then
    shift
fi
