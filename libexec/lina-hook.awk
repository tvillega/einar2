function trim(str) {
    gsub(/^[[:space:]]+|[[:space:]]+$/, "", str)
    return str
}

function extract_section_name(raw_line,    sec) {
    sec = raw_line
    sub(/^\[/, "", sec)
    sub(/\][[:space:]]*$/, "", sec)
    return trim(sec)
}

function should_skip_line(raw_line) {
    return (raw_line ~ /^[[:space:]]*(#|;|$)/)
}

function is_section_header(raw_line) {
    return (raw_line ~ /^\[.*\]/)
}

function match_key_value(raw_line, target_key,    eq_pos, key, val) {
    eq_pos = index(raw_line, "=")
    if (eq_pos == 0) {
        return ""
    }

    key = trim(substr(raw_line, 1, eq_pos - 1))
    if (key != target_key) {
        return ""
    }

    val = trim(substr(raw_line, eq_pos + 1))
    return val
}

BEGIN {
    current_sec = ""
    found_val = ""

    while ((getline line < hook_file) > 0) {
        if (should_skip_line(line)) {
            continue
        }

        if (is_section_header(line)) {
            current_sec = extract_section_name(line)
            continue
        }

        if (current_sec != target_sec) {
            continue
        }

        found_val = match_key_value(line, target_key)
        if (found_val != "") {
            printf "%s\n", found_val
            break
        }
    }

    close(hook_file)
    exit 0
}
