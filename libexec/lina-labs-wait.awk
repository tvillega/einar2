function usage() {
  print "Usage: awk -f lina-labs-wait.awk -v lab=<norm_lab> -v mode=<start|stop> [-v ready_cmd=<cmd>] [-v timeout=<sec>]" > "/dev/stderr"
  exit 2
}

function shell_quote(str,    sq, escaped, q_pat) {
  sq = "\047"
  q_pat = sq
  escaped = str
  gsub(q_pat, sq "\\" sq, escaped)
  return sq escaped sq
}

function query_state(cname, missing_val,    cmd, line, out) {
  cmd = "docker inspect -f " shell_quote("{{.State.Status}}") " " shell_quote(cname) " 2>/dev/null"
  out = missing_val
  if ((cmd | getline line) > 0 && line != "") {
    out = line
  }
  close(cmd)
  return out
}

function discover_containers(prefix, names, state,    cmd, line, count, plen) {
  count = 0
  plen = length(prefix)

  cmd = "docker ps -a --format " shell_quote("{{.Names}}") " 2>/dev/null"
  while ((cmd | getline line) > 0) {
    if (index(line, prefix) == 1 && length(line) > plen) {
      count += 1
      names[count] = line
      if (!(line in state)) {
        state[line] = "unknown"
      }
    }
  }
  close(cmd)
  return count
}

BEGIN {
  if (lab == "" || (mode != "start" && mode != "stop")) {
    usage()
  }
  if (mode == "start" && ready_cmd == "") {
    ready_cmd = "sh -v"
  }
  if (timeout == "") {
    timeout = 60
  }

  prefix = "e2-" lab "-"
  elapsed = 0
  done_count = 0
  seen_any = 0

  while (1) {
    n = discover_containers(prefix, names, state)
    if (n > 0) {
      seen_any = 1
    }

    if (mode == "stop" && n == 0) {
      exit 0
    }

    for (i = 1; i <= n; i++) {
      cname = names[i]

      if (state[cname] == "done") {
        continue
      }

      if (mode == "start") {
        state[cname] = query_state(cname, "unknown")

        if (state[cname] == "exited" || state[cname] == "dead") {
          print "Container " cname " is " state[cname] "; marking done and skipping" > "/dev/stderr"
          state[cname] = "done"
          done_count += 1
          continue
        }

        if (state[cname] == "running") {
          rc = system("docker exec " shell_quote(cname) " " ready_cmd " >/dev/null 2>&1")
          if (rc == 0) {
            state[cname] = "done"
            done_count += 1
          }
        }
      } else {
        state[cname] = query_state(cname, "missing")

        if (state[cname] == "exited" || state[cname] == "dead" || state[cname] == "missing") {
          state[cname] = "done"
          done_count += 1
        }
      }
    }

    if (mode == "start" && seen_any && done_count >= n) {
      exit 0
    }

    if (mode == "stop" && done_count >= n) {
      exit 0
    }

    if (elapsed >= timeout) {
      print "Timed out waiting (" mode ") for " prefix "* (done=" done_count "/" n ")" > "/dev/stderr"
      exit 1
    }

    system("sleep 1")
    elapsed += 1
  }
}
