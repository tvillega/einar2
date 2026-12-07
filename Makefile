pkgname          = einar2
prefix          ?= /usr/local
exec_prefix      = $(prefix)
bindir           = $(exec_prefix)/bin
sbindir          = $(exec_prefix)/sbin
libdir           = $(exec_prefix)/lib/$(pkgname)
datarootdir      = $(prefix)/share
datadir          = $(datarootdir)/$(pkgname)
icondir          = $(datarootdir)/icons/hicolor
localstatedir    = /var
runstatedir      = $(localstatedir)/run
docdir           = $(datarootdir)/doc/$(pkgname)

ifeq ($(prefix),/usr)
  sysconfdir    ?= /etc/$(pkgname)
  etc_patch_rel  = ../../etc/$(pkgname)
else ifeq ($(prefix),/)
  sysconfdir    ?= /etc/$(pkgname)
  etc_patch_rel  = ../etc/$(pkgname)
else
  sysconfdir    ?= $(prefix)/etc/$(pkgname)
  etc_patch_rel  = ../etc/$(pkgname)
endif

systemdsysdir    = $(prefix)/lib/systemd/system
dockerovrdir     = /etc/systemd/system/docker.service.d

SHELL := /bin/bash

.PHONY: all install uninstall package image

all:
	@echo "Ready to install."

install:
	@echo "Installing to $(DESTDIR)$(prefix)..."

	install -d $(DESTDIR)$(bindir)
	install -d $(DESTDIR)$(libdir)
	install -d $(DESTDIR)$(datadir)
	install -d $(DESTDIR)$(docdir)
	install -d $(DESTDIR)$(datarootdir)
	install -d $(DESTDIR)$(sysconfdir)

	install -d $(DESTDIR)$(systemdsysdir)
	install -d $(DESTDIR)$(dockerovrdir)

	install -d $(DESTDIR)/etc/profile.d
	install -d $(DESTDIR)/etc/xdg/autostart
	install -d $(DESTDIR)/etc/lightdm/lightdm.conf.d
	install -d $(DESTDIR)/etc/pam.d

	install -d $(DESTDIR)$(datarootdir)/applications
	install -d $(DESTDIR)$(icondir)/128x128/apps
	install -d $(DESTDIR)$(icondir)/256x256/apps
	install -d $(DESTDIR)$(icondir)/512x512/apps
	install -d $(DESTDIR)$(datadir)/archetypes
	install -d $(DESTDIR)$(datadir)/hooks
	install -d $(DESTDIR)$(datadir)/machines
	install -d $(DESTDIR)$(datadir)/labs
	install -d $(DESTDIR)$(docdir)/advguide

	install -m 755 bin/einar2             $(DESTDIR)$(bindir)/einar2
	install -m 755 bin/einard             $(DESTDIR)$(bindir)/einard
	install -m 755 bin/eterm              $(DESTDIR)$(bindir)/eterm
	install -m 755 bin/ework              $(DESTDIR)$(bindir)/ework

	install -m 644 etc/einar2.conf        $(DESTDIR)$(sysconfdir)/einar2.conf
	install -m 644 etc/einard.conf        $(DESTDIR)$(sysconfdir)/einard.conf
	install -m 644 etc/webui.json         $(DESTDIR)$(sysconfdir)/webui.json

	install -m 644 share/icons/hicolor/128x128/apps/$(pkgname).png $(DESTDIR)$(icondir)/128x128/apps/$(pkgname).png
	install -m 644 share/icons/hicolor/128x128/apps/einar.png      $(DESTDIR)$(icondir)/128x128/apps/einar.png
	install -m 644 share/icons/hicolor/256x256/apps/$(pkgname).png $(DESTDIR)$(icondir)/256x256/apps/$(pkgname).png
	install -m 644 share/icons/hicolor/256x256/apps/einar.png      $(DESTDIR)$(icondir)/256x256/apps/einar.png
	install -m 644 share/icons/hicolor/512x512/apps/$(pkgname).png $(DESTDIR)$(icondir)/512x512/apps/$(pkgname).png
	install -m 644 share/icons/hicolor/512x512/apps/einar.png      $(DESTDIR)$(icondir)/512x512/apps/einar.png

	install -m 644 share/archetypes/*     $(DESTDIR)$(datadir)/archetypes/
	install -m 644 share/compose.yml      $(DESTDIR)$(datadir)/
	install -m 755 share/hooks/*          $(DESTDIR)$(datadir)/hooks/
	install -m 755 share/machines/*       $(DESTDIR)$(datadir)/machines/
	install -m 644 share/wallpaper.jpg    $(DESTDIR)$(datadir)/

	install -m 755 libexec/*              $(DESTDIR)$(libdir)/

	install -m 644 docs/*.md              $(DESTDIR)$(docdir)/
	install -m 644 docs/advguide/*.md     $(DESTDIR)$(docdir)/advguide/

	install -m 644 etc/profile.d/*                                   $(DESTDIR)/etc/profile.d/
	install -m 644 etc/lightdm/lightdm.conf.d/einar2.conf            $(DESTDIR)/etc/lightdm/lightdm.conf.d/einar2.conf
	install -m 644 etc/pam.d/lightdm-autologin                       $(DESTDIR)/etc/pam.d/lightdm-autologin

	install -m 644 etc/systemd/system/docker.service.d/override.conf $(DESTDIR)$(dockerovrdir)/override.conf
	install -m 644 lib/systemd/system/einard.service                 $(DESTDIR)$(systemdsysdir)/einard.service

	install -m 644 etc/xdg/autostart/einar2-webui.desktop            $(DESTDIR)/etc/xdg/autostart/einar2-webui.desktop
	install -m 644 etc/xdg/autostart/poke-docker.desktop             $(DESTDIR)/etc/xdg/autostart/poke-docker.desktop

	install -m 644 share/applications/einar2-webui.desktop           $(DESTDIR)$(datarootdir)/applications/einar2-webui.desktop
	install -m 644 share/applications/einar2-docs.desktop            $(DESTDIR)$(datarootdir)/applications/einar2-docs.desktop
	install -m 644 share/applications/einar-website.desktop          $(DESTDIR)$(datarootdir)/applications/einar-website.desktop

	# Patch paths on executables
	for bin in $(pkgname) einard ework eterm; do \
		sed -i 's|/libexec|/lib/$(pkgname)|g' $(DESTDIR)$(bindir)/$$bin; \
		sed -i 's|/share|/share/$(pkgname)|g' $(DESTDIR)$(bindir)/$$bin; \
		sed -i '/PKG_ETC_DIR=/s|/etc|/$(etc_patch_rel)|g' $(DESTDIR)$(bindir)/$$bin; \
	done

# Package notes (yes, no indent here)
ifneq ($(wildcard notes),)
		install -m 644 notes $(DESTDIR)$(datadir)/notes
endif

	# Package manifest for better uninstallation
	find $(DESTDIR) -mindepth 1 | sed 's|^$(DESTDIR)||' | sort > $(DESTDIR)$(datadir)/files.list

uninstall:
	@echo "Uninstalling from $(DESTDIR)$(prefix)..."

	rm -f $(DESTDIR)$(bindir)/einar2
	rm -f $(DESTDIR)$(bindir)/einard
	rm -f $(DESTDIR)$(bindir)/eterm
	rm -f $(DESTDIR)$(bindir)/ework

	rm -f $(DESTDIR)$(icondir)/128x128/apps/$(pkgname).png
	rm -f $(DESTDIR)$(icondir)/128x128/apps/einar.png
	rm -f $(DESTDIR)$(icondir)/256x256/apps/$(pkgname).png
	rm -f $(DESTDIR)$(icondir)/256x256/apps/einar.png
	rm -f $(DESTDIR)$(icondir)/512x512/apps/$(pkgname).png
	rm -f $(DESTDIR)$(icondir)/512x512/apps/einar.png

	rm -f $(DESTDIR)$(dockerovrdir)/override.conf
	rm -f $(DESTDIR)/etc/profile.d/einar2-utils.sh
	rm -f $(DESTDIR)/etc/lightdm/lightdm.conf.d/einar2.conf
	rm -f $(DESTDIR)/etc/pam.d/lightdm-autologin
	rm -f $(DESTDIR)$(systemdsysdir)/einard.service
	rm -f $(DESTDIR)/etc/xdg/autostart/einar2-webui.desktop
	rm -f $(DESTDIR)/etc/xdg/autostart/poke-docker.desktop
	rm -f $(DESTDIR)/usr/share/applications/einar2-webui.desktop
	rm -f $(DESTDIR)/usr/share/applications/einar2-docs.desktop
	rm -f $(DESTDIR)/usr/share/applications/einar-website.desktop

	rm -rf $(DESTDIR)$(libdir)
	rm -rf $(DESTDIR)$(datadir)
	rm -rf $(DESTDIR)$(docdir)
	rm -rf $(DESTDIR)$(sysconfdir)
	rm -rf $(DESTDIR)$(dockerovrdir)

package:
	@echo "Building package..."

	rm -rf ./dist/temp-pkg ./dist/einar2-utils.tar.gz
	$(MAKE) install DESTDIR=./dist/temp-pkg prefix=/usr
	tar -czf dist/einar2-utils.tar.gz -C ./dist/temp-pkg .
	rm -rf ./dist/temp-pkg

	@echo "Package ready: ./dist/einar2-utils.tar.gz"

image:
	@echo "Building image..."

	rm -f ./dist/einar2-image.tar.gz
	docker build -t tvillega/einar2:latest .
	docker save tvillega/einar2:latest | gzip > dist/einar2-image.tar.gz
	@echo "Image ready: ./dist/einar2-image.tar.gz"

include mk/vm-utils.mk
include mk/vm-stage1.mk
include mk/vm-stage2.mk
include mk/vm-stage2-flavor.mk
