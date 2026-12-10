(() => {
    if (typeof window.LuhnifyScanConfig === 'undefined') {
        return;
    }

    const { ajaxUrl, nonce, i18n = {} } = window.LuhnifyScanConfig;
    const txt = {
        selectCountry: i18n.selectCountry || 'Select a country',
        loadingCountries: i18n.loadingCountries || 'Loading countries...',
        errorLoadingCountries: i18n.errorLoadingCountries || 'Could not load countries.',
        selectCountryFirst: i18n.selectCountryFirst || 'Select a country first',
        selectDocType: i18n.selectDocType || 'Select document type',
        loadingDocTypes: i18n.loadingDocTypes || 'Loading document types...',
        errorLoadingDocTypes: i18n.errorLoadingDocTypes || 'Could not load document types.',
        selectCountryAndDocType: i18n.selectCountryAndDocType || 'Select a country and document type before validating.',
        invalidDocument: i18n.invalidDocument || 'Invalid document.',
        validationError: i18n.validationError || 'Could not validate document.',
        networkError: i18n.networkError || 'Network error during validation.',
        sessionExpired: i18n.sessionExpired || 'The page has expired. Please reload it and try again.',
        tooManyRequests: i18n.tooManyRequests || 'Too many requests. Please wait a moment and try again.',
    };

    let countriesPromise = null;
    const docsCache = new Map();

    const postAjax = async (action, params = {}) => {
        const body = new URLSearchParams({ action, nonce, ...params });
        const res = await fetch(ajaxUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: body.toString(),
        });

        // admin-ajax answers "-1" (not JSON) when the nonce has expired, e.g. on cached pages.
        if (res.status === 403) {
            return { success: false, data: { message: txt.sessionExpired } };
        }
        if (res.status === 429) {
            return { success: false, data: { message: txt.tooManyRequests } };
        }

        try {
            return await res.json();
        } catch (_) {
            return { success: false, data: { message: txt.validationError } };
        }
    };

    const setFeedback = (feedback, message = '') => {
        if (!feedback) return;
        const text = message.trim();
        if (!text) {
            feedback.textContent = '';
            feedback.hidden = true;
            return;
        }
        feedback.textContent = text;
        feedback.hidden = false;
    };

    const setInputState = (input, feedback, state, message = '') => {
        input.classList.remove('is-loading', 'is-valid', 'is-invalid');

        if (state === 'loading') {
            input.classList.add('is-loading');
            input.setCustomValidity('');
            setFeedback(feedback, '');
            return;
        }

        if (state === 'valid') {
            input.classList.add('is-valid');
            input.setCustomValidity('');
            setFeedback(feedback, '');
            return;
        }

        if (state === 'invalid') {
            input.classList.add('is-invalid');
            const msg = message || txt.invalidDocument;
            input.setCustomValidity(msg);
            setFeedback(feedback, msg);
            return;
        }

        if (state === 'error') {
            // A service error is not a verdict on the document: do not block the form with it.
            input.classList.add('is-invalid');
            input.setCustomValidity('');
            setFeedback(feedback, message || txt.validationError);
            return;
        }

        input.setCustomValidity('');
        setFeedback(feedback, '');
    };

    const loadCountries = async () => {
        if (!countriesPromise) {
            countriesPromise = postAjax('luhnify_get_countries');
        }
        const json = await countriesPromise;
        if (!json.success || !Array.isArray(json.data)) {
            throw new Error(json.data?.message || txt.errorLoadingCountries);
        }
        return json.data;
    };

    const loadDocumentsForCountry = async (countryCode) => {
        const code = (countryCode || '').toLowerCase();
        if (!code) return [];
        if (docsCache.has(code)) return docsCache.get(code);

        const json = await postAjax('luhnify_get_country_documents', { country_code: code });
        if (!json.success) {
            throw new Error(json.data?.message || txt.errorLoadingDocTypes);
        }
        const list = Array.isArray(json.data?.documents) ? json.data.documents : [];
        docsCache.set(code, list);
        return list;
    };

    const populateDocTypes = async (container, countryCode, preferredDocType = '') => {
        const docSelect = container.querySelector('select[data-luhnify-doc-type-input]');
        const numInput = container.querySelector('[data-luhnify-validate]');
        const feedback = container.querySelector('.luhnify-feedback');

        if (!(docSelect instanceof HTMLSelectElement)) {
            return;
        }

        if (!countryCode) {
            docSelect.innerHTML = `<option value="">${txt.selectCountryFirst}</option>`;
            if (numInput instanceof HTMLInputElement) {
                numInput.placeholder = '';
            }
            return;
        }

        docSelect.innerHTML = `<option value="">${txt.loadingDocTypes}</option>`;

        try {
            const docs = await loadDocumentsForCountry(countryCode);
            docSelect.innerHTML = `<option value="">${txt.selectDocType}</option>`;

            let matchedDoc = null;
            for (const item of docs) {
                const typeCode = String(item.document_type || '').toLowerCase();
                const label = String(item.document_name || typeCode.toUpperCase());
                const option = document.createElement('option');
                option.value = typeCode;
                option.textContent = label;
                option.dataset.example = String(item.document_number_example || '');
                if (preferredDocType && typeCode === preferredDocType.toLowerCase()) {
                    option.selected = true;
                    matchedDoc = item;
                }
                docSelect.appendChild(option);
            }

            if (!matchedDoc && docs.length === 1) {
                docSelect.selectedIndex = 1;
                matchedDoc = docs[0];
            }

            if (numInput instanceof HTMLInputElement) {
                numInput.placeholder = matchedDoc?.document_number_example || '';
            }
        } catch (err) {
            docSelect.innerHTML = `<option value="">${txt.errorLoadingDocTypes}</option>`;
            setFeedback(feedback, err.message);
        }
    };

    const validateContainer = async (container) => {
        const countryEl = container.querySelector('[data-luhnify-country-input]');
        const docTypeEl = container.querySelector('[data-luhnify-doc-type-input]');
        const numInput = container.querySelector('[data-luhnify-validate]');
        const feedback = container.querySelector('.luhnify-feedback');

        if (!(numInput instanceof HTMLInputElement)) {
            return;
        }

        const countryCode = countryEl
            ? (countryEl.value || container.dataset.luhnifyDefaultCountry || '')
            : (numInput.dataset.luhnifyCountry || container.dataset.luhnifyDefaultCountry || '');

        const documentType = docTypeEl
            ? (docTypeEl.value || container.dataset.luhnifyDefaultDocType || '')
            : (numInput.dataset.luhnifyDocType || container.dataset.luhnifyDefaultDocType || '');

        const documentNumber = numInput.value.trim();

        if (!documentNumber) {
            numInput.dataset.luhnifyLastSig = '';
            setInputState(numInput, feedback, 'clear');
            return;
        }

        if (!countryCode || !documentType) {
            setInputState(numInput, feedback, 'invalid', txt.selectCountryAndDocType);
            return;
        }

        const signature = `${countryCode}:${documentType}:${documentNumber}`;
        // Skip only real verdicts; service errors must be retryable with the same number.
        if (
            numInput.dataset.luhnifyLastSig === signature &&
            (numInput.dataset.luhnifyValid === 'true' || numInput.dataset.luhnifyValid === 'false')
        ) {
            return;
        }
        numInput.dataset.luhnifyLastSig = signature;

        setInputState(numInput, feedback, 'loading');

        try {
            const json = await postAjax('luhnify_validate', {
                country_code: countryCode,
                document_type: documentType,
                document_number: documentNumber,
            });

            if (!json.success) {
                numInput.dataset.luhnifyValid = 'error';
                setInputState(numInput, feedback, 'error', json.data?.message || txt.validationError);
                return;
            }

            const isValid = Boolean(json.data?.valid);
            numInput.dataset.luhnifyValid = isValid ? 'true' : 'false';

            if (isValid) {
                setInputState(numInput, feedback, 'valid');
            } else {
                setInputState(numInput, feedback, 'invalid', json.data?.message || txt.invalidDocument);
            }
        } catch (_) {
            numInput.dataset.luhnifyValid = 'error';
            setInputState(numInput, feedback, 'error', txt.networkError);
        }
    };

    const initValidator = async (container) => {
        const countryEl = container.querySelector('[data-luhnify-country-input]');
        const docSelect = container.querySelector('select[data-luhnify-doc-type-input]');
        const numInput = container.querySelector('[data-luhnify-validate]');
        const feedback = container.querySelector('.luhnify-feedback');

        const defaultCountry = (container.dataset.luhnifyDefaultCountry || '').toLowerCase();
        const defaultDocType = (container.dataset.luhnifyDefaultDocType || '').toLowerCase();

        if (countryEl instanceof HTMLSelectElement) {
            try {
                const countries = await loadCountries();
                countryEl.innerHTML = `<option value="">${txt.selectCountry}</option>`;

                for (const c of countries) {
                    const code = String(c.code || '').toLowerCase();
                    const name = String(c.name || code.toUpperCase());
                    const opt = document.createElement('option');
                    opt.value = code;
                    opt.textContent = name;
                    if (defaultCountry && code === defaultCountry) {
                        opt.selected = true;
                    }
                    countryEl.appendChild(opt);
                }

                if (countryEl.value) {
                    await populateDocTypes(container, countryEl.value, defaultDocType);
                }
            } catch (err) {
                countryEl.innerHTML = `<option value="">${txt.errorLoadingCountries}</option>`;
                setFeedback(feedback, err.message);
            }

            countryEl.addEventListener('change', async () => {
                if (numInput instanceof HTMLInputElement) {
                    numInput.dataset.luhnifyLastSig = '';
                    setInputState(numInput, feedback, 'clear');
                }
                await populateDocTypes(container, countryEl.value);
            });
        } else if (defaultCountry && docSelect instanceof HTMLSelectElement) {
            await populateDocTypes(container, defaultCountry, defaultDocType);
        }

        if (docSelect instanceof HTMLSelectElement) {
            docSelect.addEventListener('change', () => {
                const selectedOpt = docSelect.options[docSelect.selectedIndex];
                if (numInput instanceof HTMLInputElement) {
                    numInput.placeholder = selectedOpt?.dataset.example || '';
                    numInput.dataset.luhnifyLastSig = '';
                    setInputState(numInput, feedback, 'clear');
                }
            });
        }

        if (numInput instanceof HTMLInputElement) {
            numInput.addEventListener('change', () => validateContainer(container));
        }
    };

    const initAll = () => {
        document.querySelectorAll('.luhnify-validator').forEach((el) => {
            if (el.dataset.luhnifyInit === '1') return;
            el.dataset.luhnifyInit = '1';
            initValidator(el);
        });
    };

    // Also covers scripts that load after DOMContentLoaded (page builders, popups).
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
})();