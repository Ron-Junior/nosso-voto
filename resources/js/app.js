import { BRAZIL_CITIES_BY_STATE } from './brazil-locations';
import { BRAZIL_SERVICE_REGIONS, normalizeRegionText, searchBrazilRegions } from './brazil-regions';

window.BRAZIL_CITIES_BY_STATE = BRAZIL_CITIES_BY_STATE;
window.BRAZIL_SERVICE_REGIONS = BRAZIL_SERVICE_REGIONS;
window.normalizeRegionText = normalizeRegionText;
window.searchBrazilRegions = searchBrazilRegions;

window.brazilCitiesFor = function (state) {
    if (!state || typeof state !== 'string') {
        return [];
    }

    return BRAZIL_CITIES_BY_STATE[state.trim().toUpperCase()] ?? [];
};

window.syncBrazilCitySelect = function (selectEl, uf, preferredCity = '', emptyLabel = 'Selecione o estado primeiro', defaultLabel = 'Selecione a cidade') {
    if (!selectEl) {
        return '';
    }

    const cities = window.brazilCitiesFor(uf);
    const currentCity = preferredCity ?? '';

    selectEl.innerHTML = '';
    const placeholder = document.createElement('option');
    placeholder.value = '';
    placeholder.textContent = cities.length === 0 ? emptyLabel : defaultLabel;
    selectEl.appendChild(placeholder);

    for (const cityName of cities) {
        const opt = document.createElement('option');
        opt.value = cityName;
        opt.textContent = cityName;
        selectEl.appendChild(opt);
    }

    selectEl.disabled = cities.length === 0;

    if (cities.includes(currentCity)) {
        selectEl.value = currentCity;

        return currentCity;
    }

    selectEl.value = '';

    return '';
};

window.copyToClipboard = async function (text, message = 'Copiado para a área de transferência.') {
    if (!text) {
        return false;
    }

    let copied = false;

    if (navigator.clipboard && window.isSecureContext) {
        try {
            await navigator.clipboard.writeText(text);
            copied = true;
        } catch (e) {
            copied = false;
        }
    }

    if (!copied) {
        const textarea = document.createElement('textarea');
        textarea.value = text;
        textarea.setAttribute('readonly', '');
        textarea.style.position = 'fixed';
        textarea.style.opacity = '0';
        document.body.appendChild(textarea);
        textarea.focus();
        textarea.select();

        try {
            copied = document.execCommand('copy');
        } catch (e) {
            copied = false;
        }

        document.body.removeChild(textarea);
    }

    if (copied && message) {
        window.dispatchEvent(new CustomEvent('client-toast', { detail: { message } }));
    }

    return copied;
};
