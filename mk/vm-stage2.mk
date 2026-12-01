STAGE2_HEADLESS_IMG := dist/einar2-stage2-headless.img

.PHONY: stage2 stage2-config stage2-apt-firefox stage2-apt-docker stage2-apt stage2-install stage2-bootstrap

stage2:
	@echo "==> Starting Stage 2 (headless) VM build process..."
	@echo "==> [1/8] Creating Stage 2 headless overlay disk..."
	@$(MAKE) stage-disk \
		STAGE_IMG="$(STAGE2_HEADLESS_IMG)" \
		STAGE_BACKING="einar2-stage1.img" \
		STAGE_LABEL="headless" \
		STAGE_FAIL_MSG="Stage 2 headless overlay creation failed."
	@echo "==> [2/8] Mounting filesystems..."
	@$(MAKE) stage-mount STAGE_IMG="$(STAGE2_HEADLESS_IMG)"
	@echo "==> [3/8] Writing system configurations..."
	@$(MAKE) stage2-config
	@echo "==> [4/8] Setting up external APT repositories..."
	@$(MAKE) stage2-apt
	@echo "==> [5/8] Running package installation and chroot setup..."
	@$(MAKE) stage2-install
	@echo "==> [6/8] Installing bootstrap instructions..."
	@$(MAKE) stage2-bootstrap
	@echo "==> [7/8] Setting image as read-only..."
	@$(MAKE) stage-readonly STAGE_IMG="$(STAGE2_HEADLESS_IMG)"
	@echo "==> [8/8] Unmounting and cleaning up..."
	@$(MAKE) stage-umount STAGE_IMG="$(STAGE2_HEADLESS_IMG)"
	@echo "==> Stage 2 completed successfully: $(STAGE2_HEADLESS_IMG) is ready."

stage2-config:
	@set -e; \
	trap 'echo "==> ERROR: Configuration failed."; exit 1' ERR; \
	echo "  -> Configuring initrd and vmlinuz symlink rules..."; \
	{ \
		printf "do_symlinks   = yes\n"; \
		printf "do_bootloader = no\n"; \
	} > dist/mnt/etc/kernel-img.conf; \
	echo "  -> Generating filesystem table (fstab)..."; \
	genfstab -U dist/mnt >> dist/mnt/etc/fstab; \
	echo "  -> Capturing root partition UUID for kernel command line..."; \
	ROOT_UUID=$$(blkid -s UUID -o value /dev/nbd0p2); \
	mkdir -p dist/mnt/etc/kernel; \
	echo "root=UUID=$$ROOT_UUID" > dist/mnt/etc/kernel/cmdline; \
	echo "  -> Configuring hostname and hosts file..."; \
	echo "einar2" > dist/mnt/etc/hostname; \
	echo "127.0.1.1 einar2" >> dist/mnt/etc/hosts; \
	echo "==> System configurations written successfully."

stage2-apt-firefox:
	@set -e; \
	echo "  -> Setting up Mozilla APT repository for native Firefox (.deb)..."; \
	mkdir -p dist/mnt/etc/apt/keyrings; \
	wget -q https://packages.mozilla.org/apt/repo-signing-key.gpg -O- | tee dist/mnt/etc/apt/keyrings/packages.mozilla.org.asc > /dev/null; \
	echo "deb [signed-by=/etc/apt/keyrings/packages.mozilla.org.asc] https://packages.mozilla.org/apt mozilla main" | tee dist/mnt/etc/apt/sources.list.d/mozilla.list > /dev/null; \
	{ \
		printf "Package: firefox*\n"; \
		printf "Pin: origin packages.mozilla.org\n"; \
		printf "Pin-Priority: 1000\n"; \
	} > dist/mnt/etc/apt/preferences.d/mozilla; \
	echo "==> Mozilla/Firefox repository configured."

stage2-apt-docker:
	@set -e; \
	echo "  -> Setting up Docker official repository..."; \
	mkdir -p dist/mnt/etc/apt/keyrings; \
	curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o dist/mnt/etc/apt/keyrings/docker.asc; \
	chmod a+r dist/mnt/etc/apt/keyrings/docker.asc; \
	echo "deb [signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu resolute stable" | tee dist/mnt/etc/apt/sources.list.d/docker.list > /dev/null; \
	echo "==> Docker repository configured."

stage2-apt:
	@set -e; \
	echo "  -> Disabling recommended and suggested packages globally..."; \
	mkdir -p dist/mnt/etc/apt/apt.conf.d; \
	{ \
		printf "APT::Install-Recommends \"false\";\n"; \
		printf "APT::Install-Suggests \"false\";\n"; \
	} > dist/mnt/etc/apt/apt.conf.d/99no-recommends; \
	echo "  -> Blocking snapd and unnecessary packages via apt preferences..."; \
	mkdir -p dist/mnt/etc/apt/preferences.d; \
	{ \
		printf "Package: grub-common grub2-common grub-pc grub-pc-bin grub-gfxpayload-lists\n"; \
		printf "Pin: release *\n"; \
		printf "Pin-Priority: -1\n\n"; \
		printf "Package: snapd\n"; \
		printf "Pin: release *\n"; \
		printf "Pin-Priority: -1\n\n"; \
		printf "Package: cloud-init landscape-common popularity-contest ubuntu-advantage-tools\n"; \
		printf "Pin: release *\n"; \
		printf "Pin-Priority: -1\n"; \
	} > dist/mnt/etc/apt/preferences.d/ignored-packages; \
	echo "  -> Adding base Ubuntu apt repositories..."; \
	{ \
		printf "deb https://mirror.hnd.cl/ubuntu/ resolute        main restricted universe\n"; \
		printf "deb https://mirror.hnd.cl/ubuntu/ resolute-security   main restricted universe\n"; \
		printf "deb https://mirror.hnd.cl/ubuntu/ resolute-updates    main restricted universe\n"; \
	} > dist/mnt/etc/apt/sources.list
	@$(MAKE) stage2-apt-firefox
	@$(MAKE) stage2-apt-docker
	@echo "==> All APT repositories and preferences configured."

stage2-install:
	@set -e; \
	trap 'echo "==> ERROR: Installation/Chroot step failed."; exit 1' ERR; \
	echo "  -> Entering chroot and updating system packages..."; \
	{ \
		printf "export DEBIAN_FRONTEND=noninteractive\n"; \
		printf "export PATH=\"/usr/sbin:/usr/bin:/sbin:/bin\"\n"; \
		printf "apt update && apt upgrade -y\n\n"; \
		printf "echo \"  -> Installing essential system and utility packages...\"\n"; \
		printf "apt install -y linux-image-virtual initramfs-tools systemd-boot curl dhcpcd nano zstd wireshark dnsutils tcpdump ncat socat nmap hping3 docker-ce docker-ce-cli containerd.io docker-compose-plugin\n\n"; \
		printf "echo \"  -> Setting root password...\"\n"; \
		printf "echo \"root:einar2\" | chpasswd\n"; \
	} | arch-chroot dist/mnt bash -s; \
	echo "==> Package installation and chroot setup completed."

stage2-bootstrap:
	@set -e; \
	echo "  -> Installing bootstrap..."; \
	cp bin/bootstrap dist/mnt/usr/bin/bootstrap; \
	chmod +x dist/mnt/usr/bin/bootstrap; \
	echo "==> Bootstrap installed successfully."
