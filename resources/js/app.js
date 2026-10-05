import '../css/app.css';

// Landing page behaviour: mobile menu and smooth in-page scrolling.
document.addEventListener('DOMContentLoaded', () => {
    const menuButton = document.querySelector('[data-mobile-menu-toggle]');
    const menu = document.getElementById('mobile-menu');

    menuButton?.addEventListener('click', () => menu?.classList.toggle('hidden'));

    document.querySelectorAll('a[href^="#"]').forEach((anchor) => {
        anchor.addEventListener('click', (event) => {
            const target = document.querySelector(anchor.getAttribute('href'));

            if (target) {
                event.preventDefault();
                target.scrollIntoView({ behavior: 'smooth' });
            }
        });
    });
});
