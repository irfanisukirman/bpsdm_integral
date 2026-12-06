(() => {
    const form = document.getElementById('reusableForm');
    const allSteps = [...form.querySelectorAll('.profile-step')];
    const category = form.elements.profile_category;
    const asnStep = form.querySelector('[data-asn-step]');
    let steps = allSteps;
    const links = [...document.querySelectorAll('[data-go-step]')];
    const previous = document.getElementById('profilePrevious');
    const next = document.getElementById('profileNext');
    const submit = document.getElementById('btnSubmitForm');
    const submitIcon = submit.querySelector('[data-submit-icon]');
    const submitSpinner = submit.querySelector('[data-submit-spinner]');
    const status = document.getElementById('profileStepStatus');
    const error = document.getElementById('profileStepError');
    let current = 0;
    function setSubmitting(submitting) {
        submit.disabled = submitting;
        submitIcon.hidden = submitting;
        submitSpinner.hidden = !submitting;
        status.textContent = submitting ? 'Profil sedang disimpan…' : `Langkah ${current + 1} dari ${steps.length}`;
    }

    function applyCategory() {
        const skipAsn = category?.value === 'public';
        if (asnStep) asnStep.querySelector('fieldset').disabled = skipAsn;
        steps = allSteps.filter(step => step !== asnStep || !skipAsn);
        form.ownerDocument.querySelector('.profile-progress').style.setProperty('--profile-step-count', steps.length);
    }

    function show(index, focus = true) {
        current = index;
        allSteps.forEach(step => { step.hidden = step !== steps[index]; });
        links.forEach(link => {
            const i = steps.indexOf(allSteps[Number(link.dataset.goStep)]);
            link.closest('li').hidden = i < 0;
            link.querySelector('span').textContent = i + 1;
            link.classList.toggle('is-complete', i < index);
            if (i === index) link.setAttribute('aria-current', 'step');
            else link.removeAttribute('aria-current');
        });
        previous.hidden = index === 0;
        next.hidden = index === steps.length - 1;
        submit.hidden = index !== steps.length - 1;
        status.textContent = `Langkah ${index + 1} dari ${steps.length}`;
        error.hidden = true;
        if (focus) {
            const title = steps[index].querySelector('.form-section-title');
            title.setAttribute('tabindex', '-1');
            title.focus({preventScroll: true});
            steps[index].scrollIntoView({block: 'start', behavior: 'smooth'});
        }
    }
    function valid(index) {
        const fields = [...steps[index].querySelectorAll('input,select,textarea')];
        for (const field of fields) {
            field.classList.remove('is-invalid');
            const missing = field.required && !field.value.trim();
            if (missing || (!field.disabled && !field.checkValidity())) {
                show(index);
                field.classList.add('is-invalid');
                error.textContent = field.disabled ? 'Tunggu data wilayah selesai dimuat atau muat ulang halaman jika koneksi bermasalah.' : 'Lengkapi isian wajib dengan benar sebelum melanjutkan.';
                error.hidden = false;
                if (field.type !== 'hidden' && !field.disabled) {
                    if (window.jQuery && jQuery(field).hasClass('select2-hidden-accessible')) jQuery(field).select2('open');
                    else { field.focus(); field.reportValidity(); }
                }
                return false;
            }
        }
        const password = form.elements.password;
        if (index === 0 && password && password.value !== form.elements.password_confirmation.value) {
            error.textContent = 'Konfirmasi password belum sama dengan password baru.';
            error.hidden = false;
            form.elements.password_confirmation.focus();
            return false;
        }
        return true;
    }
    function go(index) {
        if (submit.disabled) return;
        if (index > current) {
            for (let i = 0; i < index; i++) if (!valid(i)) return;
        }
        show(index);
    }
    previous.addEventListener('click', () => go(current - 1));
    next.addEventListener('click', () => go(current + 1));
    links.forEach(link => link.addEventListener('click', () => go(steps.indexOf(allSteps[Number(link.dataset.goStep)]))));
    category?.addEventListener('change', () => {
        applyCategory();
        show(0, false);
    });
    form.addEventListener('submit', event => {
        if (submit.disabled) { event.preventDefault(); return; }
        for (let i = 0; i < steps.length; i++) {
            if (!valid(i)) { event.preventDefault(); return; }
        }
        if (current !== steps.length - 1) { event.preventDefault(); go(current + 1); return; }
        setSubmitting(true);
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted) setSubmitting(false);
    });
    // Server validation returns to the section containing the first invalid field.
    applyCategory();
    const invalidNames = JSON.parse(form.dataset.errorFields || '[]');
    const invalidStep = steps.findIndex(step => [...step.querySelectorAll('[name]')].some(field => invalidNames.includes(field.name)));
    show(invalidStep >= 0 ? invalidStep : 0, false);
    setSubmitting(false);
})();
