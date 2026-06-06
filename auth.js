document.querySelectorAll('.password-toggle').forEach((button) => {
    button.textContent = 'Show';

    button.addEventListener('click', () => {
        const input = button.parentElement.querySelector('.js-password');
        const show = input.type === 'password';

        input.type = show ? 'text' : 'password';
        button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        button.textContent = show ? 'Hide' : 'Show';
    });
});
