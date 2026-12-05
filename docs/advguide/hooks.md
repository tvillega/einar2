<!-- title: Create hooks -->

## Create hooks

> Inspired on Archlinux's pacman hooks.

*einar2-utils* can run pre- and post-transaction hooks from the `/usr/share/einar2/hooks/` directory; a second directory can be specified with the `USER_HOOK_DIR` variable in `einar2.conf`, which defaults to `/root/Desktop/config/hooks`. File names must be suffixed with *.hook* and their content must not prompt users for interaction.

Hooks are used, for example, in combination with `docker compose` to automatically detach network namespaces of containers when spinning down laboratories. Each `einar2` subcommands checks for matching hooks and runs them in lexicographical order.

### Pre-Transactions

Their failure aborts the execution of the subcommand.

```
[Trigger]
Command = labs
Subcommand = start

[Action]
Description = Attaching network namespaces...
When = PostTransaction
Exec = einar2 netns attach lab $1
```

### Post-Transactions

Their failure will shadow the exit code of the subcommand.

```
[Trigger]
Command = labs
Subcommand = stop

[Action]
Description = Detaching network namespaces...
When = PreTransaction
Exec = einar2 netns detach lab $1
```

You can run any arbitrary command on `Exec` as longs as it is available on your host system. The same arguments passed to the subcommand are available here as `$1`, `$2`, etc.
