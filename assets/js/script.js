document.addEventListener('DOMContentLoaded', () => {

    if (document.querySelector('.hero')) {
        animateStats();
    }
    if (document.querySelector('.team-grid')) {
        animateTeamCards();
    }

    if (document.querySelector('.tracks-table')) {
        initTableSearch('.tracks-table', '🔍 Search tracks or circuits...');
    }

    if (document.querySelector('.reserve-table')) {
        initTableSearch('.reserve-table', '🔍 Search reserves by team, driver, or nationality...');
    }

    if (document.querySelector('.standings-table')) {
        initTableSearch('.standings-table', '🔍 Search by name, team, or number...');
    }

    if (document.querySelector('.fulltime-table')) {
        initTableSearch('.fulltime-table', '🔍 Search drivers, teams, or nationality...');
    }

    initBackToTop();
    initExternalLinks();

});

function animateStats() {
    const statCards = document.querySelectorAll('.stat-card h3');

    statCards.forEach(card => {
        const finalValue = parseInt(card.textContent, 10);
        if (isNaN(finalValue)) return;

        let currentValue = 0;
        const duration = 1200;
        const stepTime = Math.max(Math.floor(duration / finalValue), 20);

        card.textContent = '0';

        const timer = setInterval(() => {
            currentValue += 1;
            card.textContent = currentValue;
            if (currentValue >= finalValue) {
                clearInterval(timer);
                card.textContent = finalValue;
            }
        }, stepTime);
    });
}

function animateTeamCards() {
    const cards = document.querySelectorAll('.team-card');

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry, index) => {
            if (entry.isIntersecting) {
                setTimeout(() => {
                    entry.target.style.opacity = '1';
                    entry.target.style.transform = 'translateY(0)';
                }, index * 60);
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.1 });

    cards.forEach(card => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        card.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
        observer.observe(card);
    });
}

function initTableSearch(tableSelector, placeholder) {
    const tables = document.querySelectorAll(tableSelector);

    tables.forEach(table => {
        // Tables inside a horizontal scroller keep the search box outside it
        const anchor = table.closest('.table-scroll') || table;

        if (anchor.parentElement.classList.contains('search-wrapper')) return;

        const wrapper = document.createElement('div');
        wrapper.className = 'search-wrapper';

        const input = document.createElement('input');
        input.type = 'text';
        input.className = 'search-input';
        input.placeholder = placeholder;
        input.setAttribute('aria-label', 'Search table');

        anchor.parentNode.insertBefore(wrapper, anchor);
        wrapper.appendChild(input);
        wrapper.appendChild(anchor);

        input.addEventListener('input', () => {
            const query = input.value.toLowerCase().trim();
            const rows = table.querySelectorAll('tbody tr');

            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(query) ? '' : 'none';
            });
        });
    });
}

function initBackToTop() {

    if (document.querySelector('.back-to-top')) return;

    const btn = document.createElement('button');
    btn.className = 'back-to-top';
    btn.innerHTML = '↑';
    btn.setAttribute('aria-label', 'Back to top');
    btn.title = 'Back to top';
    document.body.appendChild(btn);

    window.addEventListener('scroll', () => {
        if (window.scrollY > 400) {
            btn.classList.add('visible');
        } else {
            btn.classList.remove('visible');
        }
    });

    btn.addEventListener('click', () => {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });
}

function initExternalLinks() {
    const links = document.querySelectorAll('a[target="_blank"]');
    links.forEach(link => {
        link.setAttribute('rel', 'noopener noreferrer');
    });
}