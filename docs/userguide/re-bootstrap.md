<!-- title: How to fix my broken CLI -->

## Re-bootstrap

Bootstrapping is the process in which `einar2-utils` and `einar2-image` install themselves on the target system (i.e. the VM). The binary `/usr/bin/bootstrap` is bundled on every Einar2 Disk and it is run once during the creation of the Einar2 VM to ensure replicability and reduce human error.

There may be times where the CLI or the WebUI get misconfigured and enter a crash loop. The selfupdater is designed to re-apply your configurations, so you can't go back to the well-tested defaults that way. This is where you would like bootstrapping to happen again.

If you still have `einar2-utils.tar.gz` and `einar2-image.tar.gz` inside your `/root/Desktop`, you can force the bootstrapper to re-install those files and drop all backups:

```
bootstrap -L FLAVOR=lxde
```

If you erased those files, you can instruct bootstrap to fetch them first from the latest stable release on GitHub:

```
bootstrap -U FLAVOR=lxde
```

Now your CLI and WebUI have reseted their configurations. Your laboratories, archetypes and machines are not touched during this process. Only backups of configuration files are lost.
