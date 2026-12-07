function trim_right(str) {
    sub(/[[:space:]]+$/, "", str)
    return str
}

function shell_quote(str,    escaped, sq) {
    sq = "'"
    escaped = str
    gsub(/'/, sq "\\" sq, escaped)
    return sq escaped sq
}

function path_exists(path,    cmd, status) {
    cmd = "test -e " shell_quote(path) " || test -L " shell_quote(path)
    status = system(cmd)
    return (status == 0)
}

function is_regular_or_symlink_file(path,    cmd, status) {
    cmd = "test -f " shell_quote(path) " || test -L " shell_quote(path)
    status = system(cmd)
    return (status == 0)
}

function is_directory(path,    cmd, status) {
    cmd = "test -d " shell_quote(path) " && ! test -L " shell_quote(path)
    status = system(cmd)
    return (status == 0)
}

function is_einar2_path(path) {
    return (path ~ /(^|\/)einar2(\/|$)/)
}

function out(msg) {
    printf "%s\n", msg
}

function err(msg) {
    printf "%s\n", msg > "/dev/stderr"
}

function report_foreign(entry,    kind, msg) {
    if (is_directory(entry)) {
        kind = "directory"
        orphan_dirs++
    } else {
        kind = "file"
        orphan_files++
    }

    msg = sprintf("warn: orphan %s found: %s", kind, entry)
    err(msg)
}

function scan_einar2_dir(dir,    cmd, entry, quoted_dir) {
    if (!is_directory(dir)) {
        return
    }

    quoted_dir = shell_quote(dir)
    cmd = "find " quoted_dir " -mindepth 1 -maxdepth 1"

    while ((cmd | getline entry) > 0) {
        if (!(entry in expected)) {
            report_foreign(entry)
        }
    }
    close(cmd)
}

function print_notes(path,    line) {
    if (path == "" || !is_regular_or_symlink_file(path)) {
        return
    }

    out("")
    while ((getline line < path) > 0) {
        out(line)
    }
    close(path)
}

function print_orphan() {
    if (orphan_files > 0 || orphan_dirs > 0) {
        out("\nThis update orphaned some files, please remove them from your system.")
    }
}

function process_manifest_line(raw_line,    path) {
    path = trim_right(raw_line)
    if (path == "") {
        return
    }

    expected[path] = 1

    if (is_einar2_path(path)) {
        einar2_dirs[path] = 1
    }

    if (!path_exists(path)) {
        err(sprintf("WARNING: missing expected path: %s", path))
    }
}

BEGIN {
    orphan_files = 0
    orphan_dirs = 0

    if (manifest_path == "") {
        err("err: manifest_path is required")
        exit 1
    }

    if (!is_regular_or_symlink_file(manifest_path)) {
        err(sprintf("err: manifest not readable: %s", manifest_path))
        exit 1
    }

    while ((getline line < manifest_path) > 0) {
        process_manifest_line(line)
    }
    close(manifest_path)

    for (dir in einar2_dirs) {
        scan_einar2_dir(dir)
    }

    print_notes(notes_path)
    print_orphan()
    exit 0
}
