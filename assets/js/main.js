// Ibiff India - Main JS
document.addEventListener('DOMContentLoaded', function() {
    // Navbar scroll effect
    const navbar = document.querySelector('.main-navbar');
    if (navbar) {
        const updateNavbar = () => {
            if (window.scrollY > 50) {
                navbar.style.background = 'rgba(5, 10, 18, 0.96)';
                navbar.style.padding = '8px 0';
            } else {
                navbar.style.background = '#050a12';
                navbar.style.padding = '12px 0';
            }
        };
        updateNavbar();
        window.addEventListener('scroll', updateNavbar);
    }

    // Smooth Scroll
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            e.preventDefault();
            const target = document.querySelector(this.getAttribute('href'));
            if (target) {
                target.scrollIntoView({
                    behavior: 'smooth'
                });
            }
        });
    });

    // AOS Initialization (Global)
    if (typeof AOS !== 'undefined') {
        AOS.init({
            duration: 1000,
            once: true,
            offset: 100
        });
    }
});
