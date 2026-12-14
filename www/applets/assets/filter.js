const grid = document.getElementById("grid");
const cards = grid ? Array.from(grid.querySelectorAll(".card")) : [];
const searchInput = document.getElementById("searchInput");
const typeFilter = document.getElementById("typeFilter");
const tagFilter = document.getElementById("tagFilter");
const emptyNotice = document.getElementById("emptyNotice");

function filterCards() {
    const q = (searchInput?.value || "").trim().toLowerCase();
    const selectedType = typeFilter?.value || "all";
    const selectedTag = tagFilter?.value || "all";
    let visibleCount = 0;

    cards.forEach((card) => {
        const type = card.dataset.type || "";
        const tags = (card.dataset.tags || "").split(",").filter(Boolean);
        const searchText = card.dataset.search || "";

        const matchesType = selectedType === "all" || type === selectedType;
        const matchesTag = selectedTag === "all" || tags.includes(selectedTag);
        const matchesSearch = !q || searchText.includes(q);

        const show = matchesType && matchesTag && matchesSearch;
        card.hidden = !show;
        if (show) visibleCount += 1;
    });

        if (emptyNotice) {
            emptyNotice.hidden = visibleCount > 0;
        }
}

searchInput?.addEventListener("input", filterCards);
typeFilter?.addEventListener("change", filterCards);
tagFilter?.addEventListener("change", filterCards);
