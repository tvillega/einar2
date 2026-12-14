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
    .catch(error => {
        console.error('Error:', error);
    });
}

(function () {
    const searchInput = document.getElementById('searchInput');
    const sectionFilter = document.getElementById('sectionFilter');
    const stateFilter = document.getElementById('stateFilter');
    const sectionGroups = Array.from(document.querySelectorAll('#cardGrid .section-group'));
    const emptyNotice = document.getElementById('emptyNotice');

    if (!searchInput || !sectionFilter || !stateFilter || !emptyNotice) {
        return;
    }

    function applyFilters() {
        const q = searchInput.value.trim().toLowerCase();
        const sec = sectionFilter.value;
        const state = stateFilter.value;
        let totalVisible = 0;

        sectionGroups.forEach(group => {
            const cards = Array.from(group.querySelectorAll('.card'));
            const countBadge = group.querySelector('.section-count');
            let groupVisible = 0;

            cards.forEach(card => {
                const matchText = !q || card.dataset.search.includes(q);
                const matchSec = sec === 'all' || card.dataset.section === sec;
                const matchState = state === 'all' || card.dataset.state === state;
                const show = matchText && matchSec && matchState;

                card.style.display = show ? '' : 'none';
                if (show) {
                    groupVisible++;
                    totalVisible++;
                }
            });

            group.style.display = groupVisible === 0 ? 'none' : '';
            if (countBadge) {
                countBadge.textContent = groupVisible;
            }
        });

        emptyNotice.style.display = totalVisible === 0 ? '' : 'none';
    }

    searchInput.addEventListener('input', applyFilters);
    sectionFilter.addEventListener('change', applyFilters);
    stateFilter.addEventListener('change', applyFilters);
})();
