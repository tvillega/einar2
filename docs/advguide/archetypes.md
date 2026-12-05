<!-- title: Create archetypes -->

## Create archetypes

> Inspired on Hugo's archetypes.

*einar2-utils* bundles archetypes under `/usr/share/einar2/archetypes`. Each archetype templates a section of a docker compose file and contains variables surrounded by `{{` `}}` that are evaluated before writing the resulting compose. All archetypes come with a specific indentation as they are meant to be concatenated sequentially.

Most sections of a compose file are repetitive, only changing the name of the arguments used. When using an archetype we can abstract the concept of docker and focus only on the variables that define the different sections of the compose file.

If you don't want to deal with compose syntax when building services, please refer to the *machines* documentation that solely works with variables.

### Top level elements

These archetypes are prefixed with `compose-*` and define meta-attributes that constitute the structure of a compose file.

> Currently *name*, *include* and *services* are merged inside `compose-services.yml` as their content seldom changes and is always concatenated together in that order.

#### Name

Defines the name of the laboratory. Einar2 uses the `e2-<lab-name>-*` prefix to match containers that are part of a laboratory, this helps to group them when parsing them from the CLI.

Variables handled by this archetype:

* `LabName` -- the name of the laboratory.

#### Include

Defines additional files that are part of the current compose. Namely used to separate the networking on a different file. This can be used to "hardcode" services and networks from secondary compose files, allowing a laboratory to have them pre-configured and ready for use.

#### Services

Defines the containers that will simulate machines on the container. This section is meant to be concatenated by several `service-*` archetypes.

#### Networks

Defines the networks that will simulate switches on the laboratory. This section is meant to be concatenated by several `network-*` archetypes.

### Service blocks

These archetypes are prefixed with `service-*` and define attributes that constitute the structure of a service block.

> Archetypes are battle-tested and the foundation of the internal parser. Even if you use *machines* to describe services, they are converted to archetypes first.

Variables handled by this archetype:

* `Name` -- the name of the service.
* `Image` -- the docker image to use for the service.
* `DefaultGateway` -- the IP from where the service will connect to the internet.
* `Port` (optional) -- the port to bind to, only used in the `service-server.yml` archetype.

#### Join network

Following the spirit of "just append the next thing", after each service block there are several `join-network` archetypes. Each of them defines a network the service belongs to. This extends the handled variables as follows:

* `NetworkDashed` -- the name of the network this service belongs to.
* `Address` -- the IPv4 address this service is mapped to on the network.

This is handled externally but it is exclusive of the service blocks.

### Network blocks

These archetypes are prefixed with `network-` and define attributes that constitute the structure of a network block.

> Current support is limited to docker's *bridge* interfaces.

Variables handled by this archetype:

* `NetworkDashed` -- the name of the network.
* `Network` -- the IPv4 definition of the network.
* `Mask` -- the `/` shorthand of the network.
* `HostBindGateway` -- the gateway IP used by the network to reach the internet.

### Custom service

This is a special service archetype that parametrizes all variables of a service block. It exposes every parameter supported by a service and allows an arbitrary number of values for those which support it.

> Users are encouraged to use *machines* to define their custom services instead if the following variables suffice their needs.

Variable handled by this archetype.

* `Type` -- the type of service e.g. *router*, *computer*, *NAS*, etc.
* `Name` -- the name of the service e.g. *R1*, *PC1*, *N1*, etc.
* `Image` -- the docker image to use for the service.
* `Entrypoint` -- the binary or script to execute as a service.
* `Command` -- the *arguments* of the entrypoint.
* `User` -- the *user:group* combo to run as.
* `CapArray` -- the capabilities this service will have e.g. edit its network.
* `EnvArray` -- the `env=val` pairs passed to the service.
* `SysArray` -- the system changes enforced inside the container e.g. package forwarding.
* `HostName` -- the name of the prompt when you enter the service's terminal.
* `PortArray` -- the `portIN:portOUT` pairs to expose network functionality.
* `VolArray` -- the `pathIN:pathOUT` pairs to bind-mount directories.



