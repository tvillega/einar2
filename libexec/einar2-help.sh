#!/bin/sh

set -eu
IFS='
	'

if [ -z "${PKG_ROOT_DIR:-}" ]; then
    echo "err: ${0##*/} cannot be invoked directly" >&2
    exit 1
fi

print_help() {
cat << 'EOF'
usage: einar2 <command>

Networking laboratory built on top of docker.

Commands:

  init  : installs or updates einar2 utilities, daemons, and images.
  labs  : manages docker compose laboratories and container sessions.
  netns : inspects and runs commands inside container network namespaces.

Run einar2 help <command> to read about a specific command
Authored by Tom Villegas (tvillega)
EOF
}

print_help_cgroups() {
cat << 'EOF'
usage: einar2 cgroups <command>

Inspect cgroup v2 paths and resource usage for containers.

  <command> := route <lab-name> <container-name>
             | stat  <lab-name> <container-name> <controller>

  <controller> := cpu
                | io
                | mem
                | proc

Subcommands:

  route : print the cgroup v2 directory path for <container-name> in <lab-name>
  stat  : display formatted resource metrics for <controller>

Examples:

  einar2 cgroups route lab1 router
  einar2 cgroups stat lab1 router cpu
  einar2 cgroups stat lab1 router mem
  einar2 cgroups stat lab1 router io
  einar2 cgroups stat lab1 router proc
EOF
}

print_help_init() {
cat << 'EOF'
usage: einar2 init <command>

Fetch and install einar2 components and manage service lifecycle.

  <command> := selfupdate
             | utils
             | image

Subcommands:

  selfupdate : updates the utilities, the image and reloads the webui
  utils      : only downloads the utilities and installs them
  image      : only downloads the images and installs them

Examples:

  einar2 init utils
  einar2 init image
  einar2 init selfupdate
EOF
}

print_help_labs() {
cat << 'EOF'
usage: einar2 labs <command>

Manage docker compose laboratories and container shells.

  <command> := list [--json|--plain|--short] <target>
             | open container <container-name>
             | start <lab>
             | stop  <lab>

  <target>  := all
             | <lab-name>

Subcommands:

  list  : list einar2 containers
  open  : open an interactive terminal inside <container-name>
  start : bring up <lab> from ${LABS_ROOT}/<lab>/docker-compose.yml
  stop  : tear down <lab> from ${LABS_ROOT}/<lab>/docker-compose.yml

  <lab> is a directory under ${LABS_ROOT} with the following structure:

       labname
       ├── docker-compose.yml
       └── docker-compose-networks.yml

Examples:

  einar2 labs start lab1
  einar2 labs list --json all
  einar2 labs list lab1
  einar2 labs open container e2-lab1-router
  einar2 labs stop lab1
EOF
}

print_help_netns() {
cat << 'EOF'
usage: einar2 netns <command>

Inspect and execute commands inside e2-* container network namespaces.

  <command> := attach [<target>]
             | detach [<target>]
             | list
             | exec <container> <cmd...>
             | peek <container> [nsenter-opts...] <cmd...>

  <target>  := container <name>
             | lab <lab-name>
             | all

Subcommands:

  attach : bind running e2-* container network namespaces to /run/netns/<name>
  detach : remove attached e2-* entries from /run/netns/
  list   : show active network namespaces in the kernel
  exec   : run a command inside the full network namespace environment
  peek   : run a command inside the network namespace (for quick `ip` checks)

Examples:

  einar2 netns attach all
  einar2 netns attach container e2-ospf_lab_01-router-R1
  einar2 netns attach lab e2-ospf_lab_01

  einar2 netns detach all
  einar2 netns detach lab e2-ospf_lab_01
  einar2 netns detach container e2-ospf_lab_01-router-R1

  einar2 netns peek e2-ospf_lab_01-router-R1 ip addr
  einar2 netns peek e2-ospf_lab_01-router-R1 ip route

  einar2 netns exec e2-ospf_lab_01-router-R1 ls /sys/class/net
  einar2 netns exec e2-ospf_lab_01-router-R1 cat /etc/resolv.conf
EOF
}

[ -z "${1-}" ] && exit 0

while [ "${1-}" != "--" ] && [ -n "${1-}" ]; do
    case "$1" in
        help)
            print_help
            exit 0
            ;;
        cgroups)
            print_help_cgroups
            exit 0
            ;;
        init)
            print_help_init
            exit 0
            ;;
        labs)
            print_help_labs
            exit 0
            ;;
        netns)
            print_help_netns
            exit 0
            ;;
        *)
            break
            ;;
    esac
    shift
done

if [ "${1-}" = '--' ]; then
    shift
fi
