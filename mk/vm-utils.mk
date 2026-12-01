STAGE_SIZE ?= 16G
STAGE_LABEL ?= stage
STAGE_UMOUNT_UNLOAD_NBD ?= 0

.PHONY: stage-disk stage-mount stage-readonly stage-umount stage-recovery

stage-disk:
	@mkdir -p dist
	@if [ -z "$(STAGE_IMG)" ]; then \
		echo "==> ERROR: STAGE_IMG is not set." >&2; \
		exit 1; \
	fi
	@if [ -n "$(STAGE_BACKING)" ] && [ ! -f "dist/$(STAGE_BACKING)" ]; then \
		echo "==> ERROR: Backing image dist/$(STAGE_BACKING) not found." >&2; \
		exit 1; \
	fi
	@if [ -f "$(STAGE_IMG)" ]; then \
		echo "==> ERROR: $(STAGE_IMG) already exists." >&2; \
		exit 1; \
	fi
	@set -e; \
	trap 'echo "==> ERROR: $(or $(STAGE_FAIL_MSG),Disk creation failed for $(STAGE_IMG))."; rm -f "$(STAGE_IMG)"; exit 1' ERR; \
	if [ -n "$(STAGE_BACKING)" ]; then \
		echo "  -> Creating QCOW2 overlay ($(STAGE_LABEL)) backed by $(STAGE_BACKING)..."; \
		qemu-img create -f qcow2 -F qcow2 -b "$(STAGE_BACKING)" "$(STAGE_IMG)"; \
	else \
		echo "  -> Creating $(STAGE_SIZE) QCOW2 image ($(STAGE_LABEL))..."; \
		qemu-img create -f qcow2 "$(STAGE_IMG)" "$(STAGE_SIZE)"; \
	fi; \
	echo "==> Disk setup completed for $(STAGE_IMG)."

stage-mount:
	@set -e; \
	if [ -z "$(STAGE_IMG)" ]; then \
		echo "==> ERROR: STAGE_IMG is not set." >&2; \
		exit 1; \
	fi
	@set -e; \
	trap 'echo "==> ERROR: Mounting $(STAGE_IMG) failed. Rolling back..."; $(MAKE) stage-umount STAGE_IMG="$(STAGE_IMG)"; exit 1' ERR; \
	modprobe nbd max_part=8; \
	echo "  -> Connecting $(STAGE_IMG) to /dev/nbd0..."; \
	qemu-nbd --connect=/dev/nbd0 "$(STAGE_IMG)"; \
	echo "  -> Waiting for kernel to recognize partitions..."; \
	partprobe /dev/nbd0 || sleep 1; \
	echo "  -> Creating root mount directory..."; \
	mkdir -p dist/mnt; \
	echo "  -> Mounting root partition..."; \
	mount /dev/nbd0p2 dist/mnt; \
	echo "  -> Creating EFI mount directory inside root..."; \
	mkdir -p dist/mnt/efi; \
	echo "  -> Mounting EFI partition..."; \
	mount /dev/nbd0p1 dist/mnt/efi; \
	echo "==> Filesystems successfully mounted."

stage-readonly:
	@set -e; \
	if [ -z "$(STAGE_IMG)" ]; then \
		echo "==> ERROR: STAGE_IMG is not set." >&2; \
		exit 1; \
	fi; \
	if [ -f "$(STAGE_IMG)" ]; then \
		echo "  -> Removing write permissions on $(STAGE_IMG)..."; \
		chmod -w "$(STAGE_IMG)"; \
		echo "==> Image successfully locked."; \
	else \
		echo "==> ERROR: Image file $(STAGE_IMG) not found." >&2; \
		exit 1; \
	fi

stage-umount:
	@set -e; \
	echo "  -> Unmounting EFI partition..."; \
	umount -lf dist/mnt/efi 2>/dev/null || true; \
	echo "  -> Unmounting root partition..."; \
	umount -lf dist/mnt 2>/dev/null || true; \
	echo "  -> Disconnecting NBD device..."; \
	qemu-nbd --disconnect /dev/nbd0 2>/dev/null || true; \
	if [ "$(STAGE_UMOUNT_UNLOAD_NBD)" = "1" ]; then \
		sleep 1; \
		echo "  -> Unloading nbd module..."; \
		rmmod nbd 2>/dev/null || true; \
	fi; \
	echo "==> Unmount and cleanup completed successfully."

stage-recovery:
	@echo "==> Forcing recovery: unmounting, disconnecting NBD, and unloading module..."
	@umount -lf dist/mnt/efi 2>/dev/null || true
	@umount -lf dist/mnt 2>/dev/null || true
	@qemu-nbd --disconnect /dev/nbd0 2>/dev/null || true
	@rmmod nbd 2>/dev/null || true
	@echo "==> Recovery completed. NBD subsystem is reset."
