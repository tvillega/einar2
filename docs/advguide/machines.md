<!-- title: Create machines -->

## Create machines

> Because .ini is the human way.

*einar2-utils* bundles machines under `/usr/share/einar2/machines`. Each machine defines a service in a simple key-value pair. For example:

```
name = my-name
```

Keys that allow multiple values are suffixed with `Array` and have two definition modes:

* Single value

```
PortArray = "8080:80"
```

* Multi value

```
PortArray[] = "8080:80"
PortArray[] = "8443:443"
```

The following are all the supported keys under their respective sections:

> The entrypoint `/einar2/entrypoints/custom.sh` is provided so you can easily re-use the same einar2 docker image under a different `command`.

```
[Docker]
image =
entrypoint = /einar2/entrypoints/custom.sh
command =
user =

[Environments]
EnvArray =

[Capabilities]
CapArray =

[Sysctls]
SysArray =

[Volumes]
VolArray =

[Ports]
PortArray =
```

**IMPORTANT:** If you change the entrypoint or choose a non-Einar image, you'll have to configure manually the gateway for your machine as it will default to the network's.

Your gateway will still exist on the `DEFAULT_GATEWAY` environmental variable. To enforce it inside your machine, run the following oneliner on its shell:

```
CURRENT_GW=$(ip route show default | awk '{ print $3 }'); [ "$CURRENT_GW" != "$DEFAULT_GATEWAY" ] && ip route replace default via "$DEFAULT_GATEWAY"
```

If you are creating a docker image tailored to your needs, consider the following as part of your entrypoint to enforce the gateway.

```
#!/bin/sh

set -eu
IFS='
	'

CURRENT_GW=$(ip route show default | awk '{ print $3 }')

if [ "$CURRENT_GW" != "$DEFAULT_GATEWAY" ]; then
    ip route replace default via "$DEFAULT_GATEWAY"
fi

exec "$@"
```

### Mandatory attributes

To standardize the behavior of all laboratories, the following attributes are injected during the machine creation:

* `tty` and `stdin_open` to provide an SSH-like experience on the container.
* `DEFAULT_GATEWAY={{ DefaultGateway }}"` this environmental variable allows to set the gateway the machine will use to connect to the internet.
* `"NET_ADMIN"` this capability is required to run `ip` commands inside the machine.
* `net.ipv4.conf.default.rp_filter=0` and `net.ipv4.conf.all.rp_filter=0` prevents the kernel from silently drop packages when they follow different routes in and out of the container.

If any of those attributes is not desired, you'll have to build an archetype instead.

### Examples

All machines have an equivalent definition as an archetype.

#### Computer

* *Machine* definition:

```
[Docker]
entrypoint = "/einar2/entrypoints/computer.sh"
```

* *Archetype* definition:

```

  computer-{{ Name }}:
    image: {{ Image }}
    entrypoint: /einar2/entrypoints/computer.sh
    stdin_open: true
    tty: true
    cap_add:
      - NET_ADMIN
    environment:
      - DEFAULT_GATEWAY={{ DefaultGateway }}
    sysctls:
      - net.ipv4.conf.all.rp_filter=0
      - net.ipv4.conf.default.rp_filter=0
    hostname: computer-{{ Name }}
    networks:

```

#### Router

* *Machine* definition:

```
[Docker]
entrypoint = "/einar2/entrypoints/router.sh"

[Sysctls]
SysArray = "net.ipv4.ip_forward=1"

[Volumes]
VolArray = "./{{ Name }}-quagga:/etc/quagga"
```

* *Archetype* definition:

```

  router-{{ Name }}:
    image: {{ Image }}
    entrypoint: /einar2/entrypoints/router.sh
    stdin_open: true
    tty: true
    cap_add:
      - NET_ADMIN
    environment:
      - DEFAULT_GATEWAY={{ DefaultGateway }}
    sysctls:
      - net.ipv4.ip_forward=1
      - net.ipv4.conf.all.rp_filter=0
      - net.ipv4.conf.default.rp_filter=0
    hostname: router-{{ Name }}
    volumes:
      - ./{{ Name }}-quagga:/etc/quagga
    networks:
```

