// Small UX helpers only. Every rule that matters is checked again in PHP.

// Mobile menu: the Menu button shows or hides the navigation
const navToggle = document.querySelector('.nav-toggle');
const siteNav = document.querySelector('.site-nav');
if (navToggle && siteNav) {
    navToggle.addEventListener('click', function () {
        const open = siteNav.classList.toggle('open');
        navToggle.setAttribute('aria-expanded', open);
    });
}

// Forms with data-confirm ask "Are you sure?" before sending (used on delete buttons)
document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
        if (!confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    });
});
