import './native-validation.js';

const password = document.getElementById('password');
const toggle = document.getElementById('toggle-password');
const eye = document.getElementById('eye-icon');
const eyeOff = document.getElementById('eye-off-icon');

toggle.addEventListener('click', () => {
    const show = password.type === 'password';
    password.type = show ? 'text' : 'password';
    eye.classList.toggle('hidden', show);
    eyeOff.classList.toggle('hidden', !show);
    toggle.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
    toggle.setAttribute('aria-pressed', String(show));
});

const errorAlert = document.getElementById('error-alert');
if (errorAlert) {
    setTimeout(() => {
        errorAlert.classList.add('login-alert-dismissed');
        setTimeout(() => errorAlert.remove(), 500);
    }, 5000);
}
