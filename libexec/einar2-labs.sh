#!/bin/sh

set -eu
IFS='
	'

if [ -z "${PKG_ROOT_DIR:-}" ]; then
    echo "err: ${0##*/} cannot be invoked directly" >&2
    exit 1
fi

normalize_labname() {
    printf '%s' "$1" | awk '{ gsub(/[^a-zA-Z0-9-]/, "_"); print tolower($0) }'
}

jsonl_to_array() {
    awk '
    BEGIN {
        print "["
    }

    # Process non-empty lines
    NF {
        if (prev != "") {
            print prev ","
        }
        prev = $0
    }

    END {
        if (prev != "") {
            print prev
        }
        print "]"
    }
    '
}

labs_list_all_json() {
    docker ps -a --no-trunc --format '{"Name": "{{ .Names }}", "Image": "{{ .Image }}", "Networks": "{{ .Networks }}", "State": "{{ .State }}"}' | jsonl_to_array
}

labs_list_all_plain() {
    docker ps -a --no-trunc --format '{{ .Names }}\t{{ .Image }}\t{{ .Networks }}\t{{ .State }}'
}

labs_list_all_short() {
    docker ps -a --no-trunc --format '{{ .Names }}'
}

labs_list_lab_json() {
    lab_normalized=$(normalize_labname "$1")
    docker ps -a --no-trunc --filter "name=^/e2-${lab_normalized}-" --format '{"Name": "{{ .Names }}", "Image": "{{ .Image }}", "Networks": "{{ .Networks }}", "State": "{{ .State }}"}' | jsonl_to_array
}

labs_list_lab_plain() {
    lab_normalized=$(normalize_labname "$1")
    docker ps -a --no-trunc --filter "name=^/e2-${lab_normalized}-" --format '{{ .Names }}\t{{ .Image }}\t{{ .Networks }}\t{{ .State }}'
}

labs_list_lab_short() {
    lab_normalized=$(normalize_labname "$1")
    docker ps -a --no-trunc --filter "name=^/e2-${lab_normalized}-" --format '{{ .Names }}'
}

labs_list() {
    format="plain"

    while [ "$#" -gt 0 ]; do
        case "$1" in
            --json)
                format="json"
                shift
                ;;
            --plain)
                format="plain"
                shift
                ;;
            --short)
                format="short"
                shift
                ;;
            *)
                break
                ;;
        esac
    done

    if [ "$#" -eq 0 ]; then
        echo "usage: labs list [--json|--plain|--short] <target>" >&2
        exit 1
    fi

    if [ "$1" = "all" ]; then
        case "$format" in
            json)
                labs_list_all_json
                ;;
            plain)
                labs_list_all_plain
                ;;
            short)
                labs_list_all_short
                ;;
        esac
    else
        case "$format" in
            json)
                labs_list_lab_json "$1"
                ;;
            plain)
                labs_list_lab_plain "$1"
                ;;
            short)
                labs_list_lab_short "$1"
                ;;
        esac
    fi
}

labs_open_one() {
    c="${1:-}"
    if [ -z "$c" ]; then
        echo "usage: labs open container <container-name>" >&2
        return 1
    fi

    eterm docker exec -it "$c" bash
}

labs_open() {
    target="${1:-}"
    case "$target" in
        container)
            shift
            labs_open_one "${1:-}"
            return $?
            ;;
        *)
            "$PKG_LIB_DIR/e2-help.sh" labs
            return 1
            ;;
    esac
}

labs_start() {
    raw_lab="${1:-}"
    if [ -z "$raw_lab" ]; then
        echo "usage: labs start <lab-name>" >&2
        return 1
    fi

    norm_lab=$(normalize_labname "$raw_lab")

    docker compose -f "${LABS_ROOT}/${raw_lab}/docker-compose.yml" --progress plain up -d

    awk -f "${PKG_LIB_DIR}/lina-labs-wait.awk" \
        -v lab="$norm_lab" \
        -v mode="start" \
        -v ready_cmd="sh -v" \
        -v timeout="20"
}

labs_stop() {
    raw_lab="${1:-}"
    if [ -z "$raw_lab" ]; then
        echo "usage: labs stop <lab-name>" >&2
        return 1
    fi

    norm_lab=$(normalize_labname "$raw_lab")

    docker compose -f "${LABS_ROOT}/${raw_lab}/docker-compose.yml" --progress plain down

    awk -f "${PKG_LIB_DIR}/lina-labs-wait.awk" \
        -v lab="$norm_lab" \
        -v mode="stop" \
        -v timeout="20"
}

[ -z "${1-}" ] && exit 0

while [ "${1-}" != "--" ] && [ -n "${1-}" ]; do
    case "$1" in
        list)
            shift
            labs_list "$@"
            exit $?
            ;;
        open)
            shift
            labs_open "$@"
            exit $?
            ;;
        start)
            shift
            labs_start "$@"
            exit $?
            ;;
        stop)
            shift
            labs_stop "$@"
            exit $?
            ;;
        *)
            "$PKG_LIB_DIR/einar2-help.sh" labs
            exit 1
            ;;
    esac
    shift
done

if [ "${1-}" = '--' ]; then
    shift
fi
