document.addEventListener('DOMContentLoaded', () => {
    const searchInput = document.getElementById('appletSearch');
    const typeSelect = document.getElementById('appletTypeFilter');
    const cards = Array.from(document.querySelectorAll('.card[data-name]'));
    const emptyFilterNotice = document.getElementById('emptyFilterNotice');
    const launchBanner = document.getElementById('launchBanner');

    function showBanner(message, isOk) {
        if (!launchBanner) {
            alert(message);
            return;
        }
        launchBanner.textContent = message;
        launchBanner.style.display = 'block';
        launchBanner.style.borderLeftColor = isOk ? '#099cec' : '#dc2626';
    }

    function applyFilters() {
        const query = (searchInput ? searchInput.value : '').trim().toLowerCase();
        const typeFilter = typeSelect ? typeSelect.value : 'all';
        let visibleCount = 0;

        cards.forEach((card) => {
            const name = card.dataset.name || '';
            const slug = card.dataset.slug || '';
            const summary = card.dataset.summary || '';
            const type = card.dataset.type || '';

            const matchesType = typeFilter === 'all' || type === typeFilter;
            const matchesText =
            query === '' ||
            name.includes(query) ||
            slug.includes(query) ||
            summary.includes(query);

            const show = matchesType && matchesText;
            card.style.display = show ? '' : 'none';
            if (show) {
                visibleCount += 1;
            }
        });

        if (emptyFilterNotice && cards.length > 0) {
            emptyFilterNotice.style.display = visibleCount === 0 ? 'block' : 'none';
        }
    }

    if (searchInput) {
        searchInput.addEventListener('input', applyFilters);
    }
    if (typeSelect) {
        typeSelect.addEventListener('change', applyFilters);
    }

    document.querySelectorAll('[data-launch-form]').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const btn = form.querySelector('button[type="submit"]');
            const formData = new FormData(form);

            if (btn) {
                btn.disabled = true;
            }

            try {
                const response = await fetch(form.action || window.location.href, {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: formData,
                });
                const data = await response.json();
                const message = data.message || (data.ok ? 'Applet launched' : 'Launch failed');
                showBanner(message, Boolean(data.ok));
            } catch (err) {
                form.submit();
            } finally {
                if (btn) {
                    btn.disabled = false;
                }
            }
        });
    });
});
