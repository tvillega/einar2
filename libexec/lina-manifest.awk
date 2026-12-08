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
    return (path == "/etc/einar2" || \
    path == "/usr/lib/einar2" || \
    path == "/usr/share/doc/einar2" || \
    path == "/usr/share/doc/einar2/advguide" || \
    path == "/usr/share/einar2" || \
    path == "/usr/share/einar2/archetypes" || \
    path == "/usr/share/einar2/hooks" || \
    path == "/usr/share/einar2/labs" || \
    path == "/usr/share/einar2/machines")
}

function is_protected_system_dir(path) {
    return (path == "/" || \
    path == "/etc" || \
    path == "/etc/lightdm" || \
    path == "/etc/lightdm/lightdm.conf.d" || \
    path == "/etc/pam.d" || \
    path == "/etc/profile.d" || \
    path == "/etc/systemd" || \
    path == "/etc/systemd/system" || \
    path == "/etc/xdg" || \
    path == "/etc/xdg/autostart" || \
    path == "/usr" || \
    path == "/usr/bin" || \
    path == "/usr/lib" || \
    path == "/usr/lib/systemd" || \
    path == "/usr/lib/systemd/system" || \
    path == "/usr/share" || \
    path == "/usr/share/applications" || \
    path == "/usr/share/doc" || \
    path == "/usr/share/icons" || \
    path == "/usr/share/icons/hicolor" || \
    path == "/usr/share/icons/hicolor/128x128" || \
    path == "/usr/share/icons/hicolor/128x128/apps" || \
    path == "/usr/share/icons/hicolor/256x256" || \
    path == "/usr/share/icons/hicolor/256x256/apps" || \
    path == "/usr/share/icons/hicolor/512x512" || \
    path == "/usr/share/icons/hicolor/512x512/apps")
}

function path_depth(path,    tmp) {
    tmp = path
    return gsub(/\//, "/", tmp)
}

function out(msg) {
    printf "%s\n", msg
}

function err(msg) {
    printf "%s\n", msg > "/dev/stderr"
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

function process_manifest_line(raw_line,    path) {
    path = trim_right(raw_line)
    if (path == "") {
        return
    }

    expected[path] = 1

    if (is_einar2_path(path) && is_directory(path)) {
        einar2_dirs[path] = 1
    }

    if (!path_exists(path)) {
        err(sprintf("warn: missing expected path: %s", path))
    }
}

function handle_orphan(entry, should_remove,    kind, cmd, status) {
    if (is_directory(entry)) {
        kind = "directory"
        orphan_dirs++
        cmd = "rm -rf " shell_quote(entry)
    } else {
        kind = "file"
        orphan_files++
        cmd = "rm -f " shell_quote(entry)
    }

    err(sprintf("warn: orphan %s found: %s", kind, entry))

    if (!should_remove) {
        return
    }

    status = system(cmd)
    if (status == 0) {
        removed_orphans++
        out(sprintf("removed orphan %s: %s", kind, entry))
    } else {
        failed_removals++
        err(sprintf("err: failed to remove orphan %s: %s", kind, entry))
    }
}

function scan_einar2_dir(dir, should_remove,    cmd, entry, quoted_dir) {
    if (!is_directory(dir)) {
        return
    }

    quoted_dir = shell_quote(dir)
    cmd = "find " quoted_dir " -mindepth 1 -maxdepth 1"

    while ((cmd | getline entry) > 0) {
        if (!(entry in expected)) {
            handle_orphan(entry, should_remove)
        }
    }
    close(cmd)
}

function run_check(    line, dir) {
    while ((getline line < manifest_path) > 0) {
        process_manifest_line(line)
    }
    close(manifest_path)

    for (dir in einar2_dirs) {
        scan_einar2_dir(dir, 0)
    }

    print_notes(notes_path)
    if (orphan_files > 0 || orphan_dirs > 0) {
        out("\nThis update orphaned some files, please remove them from your system.")
    }
    return 0
}

function run_enforce(    line, dir) {
    while ((getline line < manifest_path) > 0) {
        process_manifest_line(line)
    }
    close(manifest_path)

    for (dir in einar2_dirs) {
        scan_einar2_dir(dir, 1)
    }

    print_notes(notes_path)
    if (orphan_files > 0 || orphan_dirs > 0) {
        out(sprintf("\nEnforced manifest: removed %d of %d orphan(s).", removed_orphans, orphan_files + orphan_dirs))
    }
    return (failed_removals > 0 ? 1 : 0)
}

function remove_manifest_path(path,    cmd, status) {
    if (is_protected_system_dir(path)) {
        return
    }

    if (!path_exists(path)) {
        return
    }

    if (is_directory(path)) {
        cmd = "rmdir " shell_quote(path) " 2>/dev/null"
    } else {
        cmd = "rm -f " shell_quote(path)
    }

    status = system(cmd)
    if (status == 0) {
        removed_entries++
        out(sprintf("removed: %s", path))
    } else if (is_directory(path)) {
        err(sprintf("warn: directory not empty, skipped: %s", path))
    } else {
        failed_removals++
        err(sprintf("err: failed to remove: %s", path))
    }
}

function run_reverse(    line, path, total_paths, i, j, di, dj, tmp) {
    total_paths = 0

    while ((getline line < manifest_path) > 0) {
        path = trim_right(line)
        if (path != "" && !(path in seen)) {
            seen[path] = 1
            paths[++total_paths] = path
        }
    }
    close(manifest_path)

    for (i = 1; i <= total_paths; i++) {
        for (j = i + 1; j <= total_paths; j++) {
            di = path_depth(paths[i])
            dj = path_depth(paths[j])
            if (dj > di || (dj == di && length(paths[j]) > length(paths[i]))) {
                tmp = paths[i]
                paths[i] = paths[j]
                paths[j] = tmp
            }
        }
    }

    for (i = 1; i <= total_paths; i++) {
        remove_manifest_path(paths[i])
    }

    print_notes(notes_path)
    out(sprintf("\nReversed manifest: removed %d path(s).", removed_entries))
    return (failed_removals > 0 ? 1 : 0)
}

BEGIN {
    orphan_files = 0
    orphan_dirs = 0
    removed_orphans = 0
    removed_entries = 0
    failed_removals = 0

    if (mode != "check" && mode != "enforce" && mode != "reverse") {
        err("err: mode must be one of: check, enforce, reverse")
        exit 1
    }

    if (manifest_path == "") {
        err("err: manifest_path is required")
        exit 1
    }

    if (!is_regular_or_symlink_file(manifest_path)) {
        err(sprintf("err: manifest not readable: %s", manifest_path))
        exit 1
    }

    if (mode == "check") {
        exit run_check()
    } else if (mode == "enforce") {
        exit run_enforce()
    } else if (mode == "reverse") {
        exit run_reverse()
    }
}
