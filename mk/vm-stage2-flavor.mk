ifeq ($(FLAVOR),mate)
STAGE2_FLAVOR := mate
else ifeq ($(FLAVOR),lxde)
STAGE2_FLAVOR := lxde
else ifeq ($(FLAVOR),xfce)
STAGE2_FLAVOR := xfce
else
STAGE2_FLAVOR :=
endif

STAGE2_FLAVOR_IMG := dist/einar2-stage2-$(STAGE2_FLAVOR).img

.PHONY: stage2-flavor stage2-install-xorg stage2-install-mate stage2-install-lxde stage2-install-xfce

stage2-flavor:
	@if [ -z "$(STAGE2_FLAVOR)" ]; then \
		echo "==> ERROR: FLAVOR must be 'mate', 'lxde', or 'xfce' (got '$(FLAVOR)')." >&2; \
		exit 1; \
	fi
	@set -e; \
	trap 'echo "==> ERROR: Flavor build failed. Rolling back..."; $(MAKE) stage-umount STAGE_IMG="$(STAGE2_FLAVOR_IMG)"; exit 1' ERR; \
	echo "==> Building Stage 2 flavor overlay ($(STAGE2_FLAVOR)) on top of headless..."; \
	$(MAKE) stage-disk \
		STAGE_IMG="$(STAGE2_FLAVOR_IMG)" \
		STAGE_BACKING="einar2-stage2-headless.img" \
		STAGE_LABEL="$(STAGE2_FLAVOR)" \
		STAGE_FAIL_MSG="Flavor overlay creation failed."; \
	$(MAKE) stage-mount STAGE_IMG="$(STAGE2_FLAVOR_IMG)"; \
	case "$(STAGE2_FLAVOR)" in \
		mate) $(MAKE) stage2-install-mate FLAVOR=$(FLAVOR) ;; \
		lxde) $(MAKE) stage2-install-lxde FLAVOR=$(FLAVOR) ;; \
		xfce) $(MAKE) stage2-install-xfce FLAVOR=$(FLAVOR) ;; \
	esac; \
	$(MAKE) stage-readonly STAGE_IMG="$(STAGE2_FLAVOR_IMG)"; \
	$(MAKE) stage-umount STAGE_IMG="$(STAGE2_FLAVOR_IMG)"; \
	echo "==> Stage 2 flavor completed successfully: $(STAGE2_FLAVOR_IMG) is ready."

stage2-install-xorg:
	@set -e; \
	trap 'echo "==> ERROR: Xorg installation failed."; exit 1' ERR; \
	echo "  -> Installing Xorg, xinit, and firefox..."; \
	{ \
		printf "export DEBIAN_FRONTEND=noninteractive\n"; \
		printf "export PATH=\"/usr/sbin:/usr/bin:/sbin:/bin\"\n"; \
		printf "apt update && apt install -y xserver-xorg xinit at-spi2-core firefox\n"; \
	} | arch-chroot dist/mnt bash -s; \
	echo "==> Xorg, xinit, and firefox installed successfully."

stage2-install-mate:
	@$(MAKE) stage2-install-xorg
	@set -e; \
	trap 'echo "==> ERROR: MATE installation failed."; exit 1' ERR; \
	echo "  -> Installing MATE desktop environment..."; \
	{ \
		printf "export DEBIAN_FRONTEND=noninteractive\n"; \
		printf "export PATH=\"/usr/sbin:/usr/bin:/sbin:/bin\"\n"; \
		printf "apt install -y mate-session-manager marco mate-panel mate-settings-daemon mate-menus mate-applets mate-notification-daemon lightdm lightdm-gtk-greeter caja mate-terminal pluma\n"; \
	} | arch-chroot dist/mnt bash -s; \
	echo "==> MATE desktop environment installed successfully."

stage2-install-lxde:
	@$(MAKE) stage2-install-xorg
	@set -e; \
	trap 'echo "==> ERROR: LXDE installation failed."; exit 1' ERR; \
	echo "  -> Installing LXDE desktop environment..."; \
	{ \
		printf "export DEBIAN_FRONTEND=noninteractive\n"; \
		printf "export PATH=\"/usr/sbin:/usr/bin:/sbin:/bin\"\n"; \
		printf "apt install -y lxde-core lxsession openbox lightdm lightdm-gtk-greeter pcmanfm lxterminal l3afpad\n"; \
	} | arch-chroot dist/mnt bash -s; \
	echo "==> LXDE desktop environment installed successfully."

stage2-install-xfce:
	@$(MAKE) stage2-install-xorg
	@set -e; \
	trap 'echo "==> ERROR: XFCE installation failed."; exit 1' ERR; \
	echo "  -> Installing minimal XFCE desktop environment..."; \
	{ \
		printf "export DEBIAN_FRONTEND=noninteractive\n"; \
		printf "export PATH=\"/usr/sbin:/usr/bin:/sbin:/bin\"\n"; \
		printf "apt install -y xfce4-session xfwm4 xfdesktop4 xfce4-panel xfce4-settings xfconf thunar xfce4-terminal mousepad lightdm lightdm-gtk-greeter\n"; \
	} | arch-chroot dist/mnt bash -s; \
	echo "==> XFCE desktop environment installed successfully."
