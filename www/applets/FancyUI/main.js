(function () {
  'use strict';

  const output = document.getElementById('output');
  const labsContainer = document.getElementById('labsContainer');
  const loadRealLabsBtn = document.getElementById('loadRealLabsBtn');
  const loadSampleBtn = document.getElementById('loadSampleBtn');
  const checkManifestBtn = document.getElementById('checkManifestBtn');

  function setOutput(payload) {
    if (!output) return;
    output.textContent = typeof payload === 'string'
    ? payload
    : JSON.stringify(payload, null, 2);
  }

  function escapeHtml(val) {
    return String(val)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
  }

  function parseLabInfo(containerName) {
    const cleanName = String(containerName || '').replace(/^\/+/, '');
    const match = /^e2-([^-]+)-(.+)$/.exec(cleanName);
    if (match) {
      return {
        labName: match[1],
        nodeName: match[2],
        fullName: cleanName,
      };
    }
    return {
      labName: 'ungrouped',
      nodeName: cleanName || '(unnamed)',
 fullName: cleanName || '(unnamed)',
    };
  }

  function groupContainersByLab(containers) {
    const grouped = new Map();

    (Array.isArray(containers) ? containers : []).forEach((item) => {
      const info = parseLabInfo(item && item.Name);
      if (!grouped.has(info.labName)) {
        grouped.set(info.labName, {
          labName: info.labName,
          nodes: [],
        });
      }
      grouped.get(info.labName).nodes.push({
        ...item,
        nodeName: info.nodeName,
        fullName: info.fullName,
      });
    });

    return Array.from(grouped.values()).sort((a, b) => a.labName.localeCompare(b.labName));
  }

  async function refreshRealLabsQuietly() {
    if (!window.EinarAppletAPI) return;
    const containers = await window.EinarAppletAPI.listAllLabs();
    renderLabs(containers);
  }

  async function handleLabLifecycle(verb, labName, cardEl) {
    const actionButtons = Array.from(cardEl.querySelectorAll('button[data-lab-action]'));
    actionButtons.forEach((btn) => {
      btn.disabled = true;
    });

    setOutput(`Running einar2 labs ${verb} ${labName}...`);

    try {
      const apiFn = verb === 'start'
      ? window.EinarAppletAPI.startLab.bind(window.EinarAppletAPI)
      : window.EinarAppletAPI.stopLab.bind(window.EinarAppletAPI);

      const res = await apiFn(labName);
      setOutput(res);

      try {
        await refreshRealLabsQuietly();
      } catch (_) {
        // Keep lifecycle response in #output if socket refresh is unavailable
      }
    } catch (err) {
      setOutput({
        ok: false,
        lab: labName,
        action: verb,
        error: String(err && err.message ? err.message : err),
      });
    } finally {
      actionButtons.forEach((btn) => {
        btn.disabled = false;
      });
    }
  }

  async function handleOpenContainer(containerName, buttonEl, isRunning) {
    if (buttonEl) buttonEl.disabled = true;
    setOutput(`Opening terminal for container ${containerName}...`);

    try {
      const res = await window.EinarAppletAPI.openContainer(containerName);
      setOutput(res);
    } catch (err) {
      setOutput({
        ok: false,
        container: containerName,
        action: 'open_container',
        error: String(err && err.message ? err.message : err),
      });
    } finally {
      if (buttonEl) {
        buttonEl.disabled = !isRunning;
      }
    }
  }

  function renderLabs(containers) {
    if (!labsContainer) return;
    labsContainer.innerHTML = '';
    const labs = groupContainersByLab(containers);

    if (labs.length === 0) {
      labsContainer.innerHTML = '<div class="sub">No containers returned by einar2 labs list.</div>';
      return;
    }

    labs.forEach((lab) => {
      const card = document.createElement('article');
      card.className = 'lab-card';

      const runningCount = lab.nodes.filter(
        (n) => String(n.State || '').toLowerCase() === 'running'
      ).length;

      const header = document.createElement('div');
      header.className = 'lab-header';

      const title = document.createElement('h2');
      title.className = 'lab-title';
      title.textContent = lab.labName;

      const count = document.createElement('span');
      count.className = 'node-count';
      count.textContent = `${runningCount}/${lab.nodes.length} running`;

      header.appendChild(title);
      header.appendChild(count);
      card.appendChild(header);

      if (lab.labName !== 'ungrouped') {
        const actions = document.createElement('div');
        actions.className = 'lab-actions';

        const startBtn = document.createElement('button');
        startBtn.type = 'button';
        startBtn.className = 'btn-sm';
        startBtn.dataset.labAction = 'start';
        startBtn.textContent = 'Start';
        startBtn.addEventListener('click', () => handleLabLifecycle('start', lab.labName, card));

        const stopBtn = document.createElement('button');
        stopBtn.type = 'button';
        stopBtn.className = 'btn-sm secondary';
        stopBtn.dataset.labAction = 'stop';
        stopBtn.textContent = 'Stop';
        stopBtn.addEventListener('click', () => handleLabLifecycle('stop', lab.labName, card));

        actions.appendChild(startBtn);
        actions.appendChild(stopBtn);
        card.appendChild(actions);
      }

      const list = document.createElement('ul');
      list.className = 'node-list';

      lab.nodes.forEach((node) => {
        const li = document.createElement('li');
        li.className = 'node-item';

        const stateLower = String(node.State || '').toLowerCase();
        const isRunning = stateLower === 'running';
        const stateClass = isRunning ? 'state-pill running' : 'state-pill';

        const top = document.createElement('div');
        top.className = 'node-top';

        const nodeNameEl = document.createElement('span');
        nodeNameEl.className = 'node-name';
        nodeNameEl.textContent = node.nodeName;

        const controls = document.createElement('div');
        controls.className = 'node-controls';

        const openBtn = document.createElement('button');
        openBtn.type = 'button';
        openBtn.className = 'btn-xs secondary';
        openBtn.textContent = 'Terminal';
        openBtn.disabled = !isRunning;
        openBtn.addEventListener('click', () => handleOpenContainer(node.fullName, openBtn, isRunning));

        const badge = document.createElement('span');
        badge.className = stateClass;
        badge.textContent = node.State || 'unknown';

        controls.appendChild(openBtn);
        controls.appendChild(badge);
        top.appendChild(nodeNameEl);
        top.appendChild(controls);

        const meta = document.createElement('div');
        meta.className = 'node-meta';
        meta.innerHTML =
        '<div><strong>Container:</strong> <code>' + escapeHtml(node.fullName) + '</code></div>' +
        '<div><strong>Image:</strong> <code>' + escapeHtml(node.Image || '') + '</code></div>' +
        '<div><strong>Networks:</strong> <code>' + escapeHtml(node.Networks || '') + '</code></div>';

        li.appendChild(top);
        li.appendChild(meta);
        list.appendChild(li);
      });

      card.appendChild(list);
      labsContainer.appendChild(card);
    });
  }

  if (loadRealLabsBtn) {
    loadRealLabsBtn.addEventListener('click', async () => {
      setOutput('Querying einar2 labs list --json all via /applets/assets/api.php...');
      try {
        const containers = await window.EinarAppletAPI.listAllLabs();
        renderLabs(containers);
        setOutput(containers);
      } catch (err) {
        if (labsContainer) labsContainer.innerHTML = '';
        setOutput({ error: String(err && err.message ? err.message : err) });
      }
    });
  }

  if (loadSampleBtn) {
    loadSampleBtn.addEventListener('click', () => {
      const sample = [
        {
          Name: 'e2-fancy-lab-01-gw',
          Image: 'tvillega/einar2:latest',
          Networks: 'e2-fancy-lab-01-net',
          State: 'running',
        },
        {
          Name: 'e2-fancy-lab-01-client',
          Image: 'tvillega/einar2:latest',
          Networks: 'e2-fancy-lab-01-net',
          State: 'exited',
        },
        {
          Name: 'e2-routing-ospf-r1',
          Image: 'tvillega/einar2:latest',
          Networks: 'e2-routing-ospf-core',
          State: 'running',
        },
      ];
      renderLabs(sample);
      setOutput(sample);
    });
  }

  if (checkManifestBtn) {
    checkManifestBtn.addEventListener('click', async () => {
      try {
        const res = await fetch('./applet.json');
        const text = await res.text();
        setOutput(text);
      } catch (err) {
        setOutput({ error: String(err) });
      }
    });
  }
})();
