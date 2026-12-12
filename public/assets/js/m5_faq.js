// RailMY Help & Contact FAQ search and single-open accordion.
document.addEventListener('DOMContentLoaded', function () {
    const list = document.getElementById('faqList');
    const search = document.getElementById('faqSearch');
    const count = document.getElementById('faqCount');
    const noResults = document.getElementById('noResults');
    const noResultsTitle = document.getElementById('noResultsTitle');

    if (!list || !search || !count || !noResults || !noResultsTitle) {
        return;
    }

    const items = Array.from(list.querySelectorAll('[data-faq-item]'));
    let openIndex = items.findIndex(function (item) {
        return item.classList.contains('open');
    });

    function setOpenItem(nextIndex) {
        openIndex = nextIndex;

        items.forEach(function (item, index) {
            const button = item.querySelector('.m5-help-question');
            const answer = item.querySelector('.m5-help-answer');
            const icon = item.querySelector('.m5-help-icon');
            const isOpen = index === openIndex && !item.hidden;

            item.classList.toggle('open', isOpen);

            if (button) {
                button.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            }

            if (answer) {
                answer.hidden = !isOpen;
            }

            if (icon) {
                icon.textContent = isOpen ? '−' : '+';
            }
        });
    }

    items.forEach(function (item, index) {
        const button = item.querySelector('.m5-help-question');

        if (!button) {
            return;
        }

        button.addEventListener('click', function () {
            const isCurrentlyOpen = index === openIndex;
            setOpenItem(isCurrentlyOpen ? -1 : index);
        });
    });

    search.addEventListener('input', function () {
        const keyword = search.value.trim().toLocaleLowerCase();
        let visibleCount = 0;

        items.forEach(function (item) {
            const matches = item.textContent.toLocaleLowerCase().includes(keyword);
            item.hidden = !matches;

            if (matches) {
                visibleCount += 1;
            }
        });

        // Searching starts with every matching answer collapsed.
        setOpenItem(-1);

        count.textContent = visibleCount + ' question(s) shown';
        noResults.hidden = visibleCount !== 0;

        if (keyword) {
            noResultsTitle.textContent = 'No FAQs match "' + search.value.trim() + '".';
        } else {
            noResultsTitle.textContent = 'No FAQs match your search.';
        }
    });
});
