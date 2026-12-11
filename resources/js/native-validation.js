// Keep native validity enabled, with Indonesian messages on every browser.
document.addEventListener('invalid', event => {
    const input = event.target;
    if (typeof input.setCustomValidity !== 'function') return;
    const validity = input.validity;
    let text = '';
    if (validity.valueMissing) text = 'Bagian ini wajib diisi.';
    else if (validity.typeMismatch) text = input.type === 'email' ? 'Masukkan alamat email yang valid. Contoh: nama@email.com.' : 'Masukkan alamat situs yang valid.';
    else if (validity.badInput) text = 'Masukkan angka yang valid.';
    else if (validity.rangeUnderflow) text = 'Nilai minimal adalah ' + input.min + '.';
    else if (validity.rangeOverflow) text = 'Nilai maksimal adalah ' + input.max + '.';
    else if (validity.tooShort) text = 'Isian minimal ' + input.minLength + ' karakter.';
    else if (validity.tooLong) text = 'Isian maksimal ' + input.maxLength + ' karakter.';
    else if (validity.patternMismatch) text = input.dataset.validationMessage || 'Format isian belum sesuai. Periksa kembali isian Anda.';
    else if (validity.stepMismatch) text = input.step === '1' || !input.step ? 'Masukkan bilangan bulat.' : 'Masukkan angka dengan kelipatan ' + input.step + '.';
    if (text) input.setCustomValidity(text);
}, true);
for (const type of ['input', 'change']) document.addEventListener(type, event => {
    const input = event.target;
    input.setCustomValidity?.('');
    if (input.type === 'radio' && input.form) {
        for (const field of input.form.elements) {
            if (field.type === 'radio' && field.name === input.name) field.setCustomValidity('');
        }
    }
}, true);
