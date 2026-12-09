// Small UX helpers only. Every rule is checked again in PHP.

// Mobile menu: the Menu button shows or hides the navigation
const navToggle = document.querySelector('.nav-toggle');
const siteNav = document.querySelector('.site-nav');
if (navToggle) {
    navToggle.addEventListener('click', function () {
        siteNav.classList.toggle('open');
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
