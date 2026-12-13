function getReloadTimeout() {
    const raw = document.body ? document.body.dataset.reloadTimeout : "";
    const parsed = parseInt(raw, 10);
    return Number.isFinite(parsed) && parsed > 0 ? parsed : 5000;
}

function callEinarDaemon(event, payload) {
    if (event) {
        event.preventDefault();
    }

    const overlay = document.getElementById("loading-overlay");
    if (overlay) {
        overlay.style.display = "flex";
    }

    fetch("/startprogram.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "payload=" + encodeURIComponent(payload)
    })
    .then(function (response) {
        return response.text();
    })
    .then(function () {
        setTimeout(function () {
            window.location.reload();
        }, getReloadTimeout());
    })
    .catch(function (err) {
        console.error("Daemon call failed:", err);
        if (overlay) {
            overlay.style.display = "none";
        }
    });
}

function callFancyEinarDaemon(event, payload) {
    if (event) {
        event.preventDefault();
    }

    const overlay = document.getElementById("loading-overlay");
    if (overlay) {
        overlay.style.display = "flex";
    }

    fetch("/startprogram.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "payload=" + encodeURIComponent(payload)
    })
    .then(function (response) {
        return response.text();
    })
    .then(function () {
        setTimeout(function () {
            window.location.reload();
        }, getReloadTimeout());
    })
    .catch(function (err) {
        console.error("Fancy daemon call failed:", err);
        if (overlay) {
            overlay.style.display = "none";
        }
    });
}

function callStreamingEinarDaemon(event, payload) {
    if (event) {
        event.preventDefault();
    }

    const overlay = document.getElementById("streaming-overlay");
    const terminal = document.getElementById("terminal-output");

    if (terminal) {
        terminal.textContent = "";
    }
    if (overlay) {
        overlay.style.display = "flex";
    }

    fetch("/startstream.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "payload=" + encodeURIComponent(payload)
    })
    .then(function (response) {
        if (!response.body) {
            return response.text().then(function (text) {
                if (terminal) {
                    terminal.textContent = text;
                }
                setTimeout(function () {
                    window.location.reload();
                }, getReloadTimeout());
            });
        }

        const reader = response.body.getReader();
        const decoder = new TextDecoder();

        function pump() {
            return reader.read().then(function (result) {
                if (result.done) {
                    setTimeout(function () {
                        window.location.reload();
                    }, getReloadTimeout());
                    return;
                }

                if (terminal) {
                    terminal.textContent += decoder.decode(result.value, { stream: true });
                    terminal.scrollTop = terminal.scrollHeight;
                }
                return pump();
            });
        }

        return pump();
    })
    .catch(function (err) {
        console.error("Streaming daemon call failed:", err);
        if (terminal) {
            terminal.textContent += "\n[Error] " + err.message;
        }
    });
}

document.addEventListener("DOMContentLoaded", function () {
    const searchInput = document.getElementById("lab-search-input");
    const clearBtn = document.getElementById("lab-search-clear");
    const noMatchesEl = document.getElementById("filter-no-matches");
    const availableCountEl = document.getElementById("available-labs-count");
    const deployedCountEl = document.getElementById("deployed-labs-count");

    if (!searchInput) {
        return;
    }

    const availableRows = Array.from(document.querySelectorAll("section.section-group:first-of-type tbody tr"));
    const labDetailsList = Array.from(document.querySelectorAll("details.lab-details"));

    labDetailsList.forEach(function (detailsEl) {
        detailsEl.dataset.userOpen = detailsEl.open ? "1" : "0";
        detailsEl.addEventListener("toggle", function () {
            if (!searchInput.value.trim()) {
                detailsEl.dataset.userOpen = detailsEl.open ? "1" : "0";
            }
        });
    });

    function applyFilter() {
        const query = searchInput.value.trim().toLowerCase();
        const hasQuery = query.length > 0;

        if (clearBtn) {
            clearBtn.style.display = hasQuery ? "" : "none";
        }

        let visibleAvailableCount = 0;
        availableRows.forEach(function (row) {
            const haystack = row.textContent.toLowerCase();
            const matches = !hasQuery || haystack.includes(query);
            row.classList.toggle("is-hidden-row", !matches);
            if (matches) {
                visibleAvailableCount += 1;
            }
        });

        let visibleDeployedGroups = 0;
        let visibleDeployedRowsTotal = 0;

        labDetailsList.forEach(function (detailsEl) {
            const summaryText = detailsEl.querySelector("summary")
            ? detailsEl.querySelector("summary").textContent.toLowerCase()
            : "";
            const groupMatchesDirectly = hasQuery && summaryText.includes(query);
            const rows = Array.from(detailsEl.querySelectorAll("tbody tr"));
            let groupVisibleRows = 0;

            rows.forEach(function (row) {
                const rowText = row.textContent.toLowerCase();
                const rowMatches = !hasQuery || groupMatchesDirectly || rowText.includes(query);
                row.classList.toggle("is-hidden-row", !rowMatches);
                if (rowMatches) {
                    groupVisibleRows += 1;
                }
            });

            visibleDeployedRowsTotal += groupVisibleRows;

            const showGroup = !hasQuery || groupVisibleRows > 0;
            detailsEl.classList.toggle("is-hidden-row", !showGroup);

            if (showGroup) {
                visibleDeployedGroups += 1;
            }

            if (hasQuery) {
                if (groupVisibleRows > 0) {
                    detailsEl.open = true;
                }
            } else {
                detailsEl.open = detailsEl.dataset.userOpen === "1";
            }
        });

        if (availableCountEl) {
            availableCountEl.textContent = hasQuery
            ? visibleAvailableCount + " / " + availableCountEl.dataset.total
            : availableCountEl.dataset.total;
        }

        if (deployedCountEl) {
            deployedCountEl.textContent = hasQuery
            ? visibleDeployedGroups + " / " + deployedCountEl.dataset.total
            : deployedCountEl.dataset.total;
        }

        if (noMatchesEl) {
            const totalVisible = visibleAvailableCount + visibleDeployedRowsTotal;
            noMatchesEl.style.display = hasQuery && totalVisible === 0 ? "block" : "none";
        }
    }

    searchInput.addEventListener("input", applyFilter);

    if (clearBtn) {
        clearBtn.addEventListener("click", function () {
            searchInput.value = "";
            applyFilter();
            searchInput.focus();
        });
    }
});
