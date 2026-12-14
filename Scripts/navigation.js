const navigation = document.querySelector('header nav');
const toggle = document.createElement('button');
toggle.type = 'button';
toggle.className = 'menu-toggle';
toggle.textContent = 'Menu';
navigation.id = 'main-navigation';
toggle.setAttribute('aria-controls', navigation.id);
toggle.setAttribute('aria-expanded', 'false');
navigation.before(toggle);

toggle.addEventListener('click', () => {
    const expanded = toggle.getAttribute('aria-expanded') === 'true';
    toggle.setAttribute('aria-expanded', String(!expanded));
});

navigation.parentElement.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
        toggle.setAttribute('aria-expanded', 'false');
        toggle.focus();
    }
});
