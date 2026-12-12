// RailMY M5 Help & Contact interactions
document.addEventListener('DOMContentLoaded', function () {
    const list = document.getElementById('faqList');
    const search = document.getElementById('faqSearch');
    const count = document.getElementById('faqCount');
    const noResults = document.getElementById('noResults');

    if (!list || !search || !count || !noResults) return;

    const items = Array.from(list.querySelectorAll('.m5-help-faq-item'));

    items.forEach(function (item) {
        const button = item.querySelector('.m5-help-question');
        const icon = item.querySelector('.m5-help-icon');
        if (!button || !icon) return;

        button.addEventListener('click', function () {
            const isOpen = item.classList.toggle('open');
            button.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            icon.textContent = isOpen ? '−' : '+';
        });
    });

    search.addEventListener('input', function () {
        const keyword = search.value.toLocaleLowerCase().trim();
        let visible = 0;

        items.forEach(function (item) {
            const matches = item.textContent.toLocaleLowerCase().includes(keyword);
            item.hidden = !matches;
            if (matches) visible++;
        });

        count.textContent = visible + (visible === 1 ? ' question shown' : ' questions shown');
        noResults.hidden = visible !== 0;
    });
});
