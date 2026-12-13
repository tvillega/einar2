function callEinarDaemon(event, payload) {
    event.preventDefault();

    fetch('/startprogram.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'payload=' + encodeURIComponent(payload)
    })
    .then(response => response.text())
    .then(() => {})
    .catch(error => { console.error('Error:', error); });
}

function callFancyEinarDaemon(event, payload) {
    event.preventDefault();
    const overlay = document.getElementById('loading-overlay');
    if (overlay) {
        overlay.style.display = 'flex';
    }

    fetch('/startprogram.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'payload=' + encodeURIComponent(payload)
    })
    .then(response => response.text())
    .then(() => {
        setTimeout(() => {
            window.location.reload();
        }, 3000);
    })
    .catch(error => {
        console.error('Error:', error);
        if (overlay) {
            overlay.style.display = 'none';
        }
    });
}

async function callStreamingEinarDaemon(event, payload) {
    event.preventDefault();

    const overlay = document.getElementById('streaming-overlay');
    const terminal = document.getElementById('terminal-output');
    const configuredTimeout = Number(document.body?.dataset?.reloadTimeout);
    const reloadTimeout = Number.isFinite(configuredTimeout) && configuredTimeout > 0
    ? configuredTimeout
    : 5000;

    if (terminal) {
        terminal.textContent = '';
    }
    if (overlay) {
        overlay.style.display = 'flex';
    }

    try {
        const response = await fetch('/startstream.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'payload=' + encodeURIComponent(payload)
        });

        if (!response.body) throw new Error('ReadableStream not supported.');

        const reader = response.body.getReader();
        const decoder = new TextDecoder();

        while (true) {
            const { value, done } = await reader.read();
            if (done) break;

            if (terminal) {
                terminal.textContent += decoder.decode(value, { stream: true });
                terminal.scrollTop = terminal.scrollHeight;
            }
        }

        setTimeout(() => {
            window.location.reload();
        }, reloadTimeout);

    } catch (error) {
        console.error('Error:', error);
        if (terminal) {
            terminal.textContent += '\n[Stream error: ' + error.message + ']';
        }
        setTimeout(() => {
            if (overlay) {
                overlay.style.display = 'none';
            }
        }, 8000);
    }
}
