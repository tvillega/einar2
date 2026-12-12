(function (global) {
    'use strict';

    const DEFAULT_ENDPOINT = '/applets/assets/api.php';

    async function requestJson(url, options) {
        const response = await fetch(url, options);
        const text = await response.text();
        let payload;

        try {
            payload = JSON.parse(text);
        } catch (err) {
            throw new Error('Invalid JSON from applet API: ' + text);
        }

        if (!response.ok || (payload && payload.ok === false)) {
            const msg = (payload && payload.error) || ('HTTP ' + response.status);
            throw new Error(msg);
        }

        return payload;
    }

    function postAction(endpoint, fields) {
        const body = new URLSearchParams();
        Object.keys(fields).forEach((key) => {
            body.set(key, String(fields[key] ?? ''));
        });

        return requestJson(endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: body.toString(),
        });
    }

    const EinarAppletAPI = {
        endpoint: DEFAULT_ENDPOINT,

        async listAllLabs() {
            const payload = await requestJson(this.endpoint + '?action=labs_list');
            return Array.isArray(payload.data) ? payload.data : [];
        },

        async listLab(labName) {
            const params = new URLSearchParams({
                action: 'lab_list',
                lab: String(labName || ''),
            });
            const payload = await requestJson(this.endpoint + '?' + params.toString());
            return Array.isArray(payload.data) ? payload.data : [];
        },

        startLab(labName) {
            return postAction(this.endpoint, {
                action: 'start_lab',
                lab: labName,
            });
        },

        stopLab(labName) {
            return postAction(this.endpoint, {
                action: 'stop_lab',
                lab: labName,
            });
        },

        launchApplet(slug, index) {
            return postAction(this.endpoint, {
                action: 'launch_applet',
                slug: slug,
                index: index,
            });
        },
        openContainer(containerName) {
            return postAction(this.endpoint, {
                action: 'open_container',
                container: containerName,
            });
        },
    };

    global.EinarAppletAPI = EinarAppletAPI;
})(window);
