(() => {
  const Shared = globalThis.NossoVotoShared;
  if (!Shared) {
    return;
  }

  const {
    APP_URL,
    DEFAULT_CATEGORIES,
    MESSAGE_TYPES,
    isPinterestUrl,
    normalizePinterestKey,
    inferTypeFromUrl,
  } = Shared;

  const connectedPanel = document.getElementById('connected-panel');
  const disconnectedPanel = document.getElementById('disconnected-panel');
  const vendorPanel = document.getElementById('vendor-panel');
  const tabActionBox = document.getElementById('tab-action-box');

  const userNameEl = document.getElementById('user-name');
  const vendorUserNameEl = document.getElementById('vendor-user-name');
  const savedCountEl = document.getElementById('saved-count');
  const tabContextLabelEl = document.getElementById('tab-context-label');
  const saveCategoryWrapper = document.getElementById('save-category-wrapper');
  const saveCategorySelect = document.getElementById('save_category');
  const tabActionBtn = document.getElementById('tab-action-btn');

  const openBoardBtn = document.getElementById('open-board-btn');
  const syncNowBtn = document.getElementById('sync-now-btn');
  const loginBtn = document.getElementById('login-btn');
  const retrySessionBtn = document.getElementById('retry-session-btn');

  const statusEl = document.getElementById('status');

  let state = {
    categories: DEFAULT_CATEGORIES,
    authState: null,
    savedItems: {},
  };

  let activePinterestTab = null;

  function setStatus(message, isError = false) {
    statusEl.textContent = message || '';
    statusEl.classList.toggle('is-error', Boolean(isError));
  }

  function sendRuntimeMessage(message) {
    return new Promise((resolve) => {
      if (typeof chrome === 'undefined' || !chrome.runtime || !chrome.runtime.sendMessage) {
        resolve({ ok: false, message: 'Extensão indisponível.' });
        return;
      }

      chrome.runtime.sendMessage(message, (response) => {
        if (chrome.runtime.lastError) {
          resolve({ ok: false, message: chrome.runtime.lastError.message });
          return;
        }
        resolve(response || { ok: false, message: 'Sem resposta da extensão.' });
      });
    });
  }

  function storageLocalGet(keys) {
    return new Promise((resolve) => {
      if (typeof chrome === 'undefined' || !chrome.storage || !chrome.storage.local) {
        resolve({});
        return;
      }
      chrome.storage.local.get(keys, (result) => resolve(result || {}));
    });
  }

  function getActiveTab() {
    return new Promise((resolve) => {
      if (typeof chrome === 'undefined' || !chrome.tabs) {
        resolve(null);
        return;
      }
      chrome.tabs.query({ active: true, currentWindow: true }, (tabs) => {
        resolve((tabs && tabs[0]) || null);
      });
    });
  }

  function populateCategories(categories) {
    const list = Array.isArray(categories) && categories.length > 0 ? categories : DEFAULT_CATEGORIES;
    const previousValue = saveCategorySelect.value;

    saveCategorySelect.innerHTML = '';

    const placeholderOption = document.createElement('option');
    placeholderOption.value = '';
    placeholderOption.disabled = true;
    placeholderOption.textContent = 'Selecione uma categoria...';
    saveCategorySelect.appendChild(placeholderOption);

    for (const cat of list) {
      const option = document.createElement('option');
      option.value = cat.key;
      option.textContent = cat.label;
      saveCategorySelect.appendChild(option);
    }

    const stillValid = previousValue && list.some((cat) => cat.key === previousValue);
    saveCategorySelect.value = stillValid ? previousValue : '';
  }

  function renderAuthPanels() {
    const auth = state.authState || {};
    const authenticated = Boolean(auth.authenticated);
    const canUseExtension = Boolean(auth.canUseExtension);

    connectedPanel.classList.toggle('hidden', !(authenticated && canUseExtension));
    vendorPanel.classList.toggle('hidden', !(authenticated && !canUseExtension));
    disconnectedPanel.classList.toggle('hidden', authenticated);

    if (authenticated && canUseExtension) {
      userNameEl.textContent = auth.user?.name || 'Conta conectada';
      savedCountEl.textContent = String(Object.keys(state.savedItems || {}).length);
    } else if (authenticated && !canUseExtension) {
      vendorUserNameEl.textContent = auth.user?.name || 'Fornecedor';
    }
  }

  function renderActiveTabAction() {
    const auth = state.authState || {};
    if (!auth.authenticated || !auth.canUseExtension) {
      tabActionBox.classList.add('hidden');
      return;
    }

    if (!activePinterestTab || !isPinterestUrl(activePinterestTab.url)) {
      tabActionBox.classList.add('hidden');
      return;
    }

    const key = normalizePinterestKey(activePinterestTab.url);
    const saved = key ? state.savedItems?.[key] : null;

    tabActionBox.classList.remove('hidden');

    if (saved) {
      const catLabel = saved.category_label || saved.category || 'Moodboard';
      saveCategoryWrapper.classList.add('hidden');
      tabContextLabelEl.textContent = `Esta página já está salva em ${catLabel}.`;
      tabActionBtn.textContent = 'Remover Página Atual do Nosso Voto';
      tabActionBtn.className = 'btn-danger';
      tabActionBtn.dataset.mode = 'remove';
      tabActionBtn.dataset.savedId = String(saved.id);
      tabActionBtn.dataset.savedKey = key || '';
      tabActionBtn.disabled = false;
    } else {
      saveCategoryWrapper.classList.remove('hidden');
      tabContextLabelEl.textContent = 'Pin ou Pasta do Pinterest detectado nesta aba.';
      tabActionBtn.textContent = 'Salvar Página Atual do Pinterest';
      tabActionBtn.className = 'btn-primary';
      tabActionBtn.dataset.mode = 'save';
      delete tabActionBtn.dataset.savedId;
      delete tabActionBtn.dataset.savedKey;
      tabActionBtn.disabled = !saveCategorySelect.value;
    }
  }

  async function refreshFromStorage() {
    const stored = await storageLocalGet([
      'categories',
      'authState',
      'savedItems',
    ]);

    state = {
      categories: Array.isArray(stored.categories) && stored.categories.length > 0
        ? stored.categories
        : DEFAULT_CATEGORIES,
      authState: stored.authState || null,
      savedItems: stored.savedItems || {},
    };

    populateCategories(state.categories);
    renderAuthPanels();
    renderActiveTabAction();
  }

  async function triggerSync(showFeedback = false) {
    setStatus(showFeedback ? 'Sincronizando com o Nosso Voto...' : '');
    const result = await sendRuntimeMessage({ type: MESSAGE_TYPES.SYNC_SESSION, force: true });
    await refreshFromStorage();

    if (showFeedback) {
      if (result.ok) {
        setStatus('Sessão e moodboard sincronizados.');
      } else {
        setStatus(result.error || 'Não foi possível conectar ao Nosso Voto.', true);
      }
    }
  }

  openBoardBtn.addEventListener('click', () => {
    const url = state.authState?.inspirationsUrl || `${APP_URL}/inspiracoes`;
    sendRuntimeMessage({ type: MESSAGE_TYPES.OPEN_URL, url });
  });

  syncNowBtn.addEventListener('click', () => {
    triggerSync(true);
  });

  loginBtn.addEventListener('click', () => {
    const url = state.authState?.loginUrl || `${APP_URL}/login`;
    sendRuntimeMessage({ type: MESSAGE_TYPES.OPEN_URL, url });
  });

  retrySessionBtn.addEventListener('click', () => {
    triggerSync(true);
  });

  saveCategorySelect.addEventListener('change', () => {
    if (tabActionBtn.dataset.mode === 'save') {
      tabActionBtn.disabled = !saveCategorySelect.value;
    }
    if (statusEl.classList.contains('is-error')) {
      setStatus('');
    }
  });

  tabActionBtn.addEventListener('click', async () => {
    if (!activePinterestTab || !isPinterestUrl(activePinterestTab.url)) {
      setStatus('Abra um Pin ou Pasta do Pinterest nesta aba.', true);
      return;
    }

    const mode = tabActionBtn.dataset.mode;

    if (mode === 'save' && !saveCategorySelect.value) {
      setStatus('Escolha uma categoria antes de salvar.', true);
      return;
    }

    tabActionBtn.classList.add('is-loading');
    tabActionBtn.disabled = true;

    if (mode === 'remove') {
      const result = await sendRuntimeMessage({
        type: MESSAGE_TYPES.REMOVE_INSPIRATION,
        payload: {
          id: Number(tabActionBtn.dataset.savedId),
          key: tabActionBtn.dataset.savedKey,
        },
      });
      tabActionBtn.classList.remove('is-loading');
      await refreshFromStorage();
      setStatus(result.message || (result.ok ? 'Removido!' : 'Erro ao remover.'), !result.ok);
      return;
    }

    const chosenCategory = saveCategorySelect.value;
    const result = await sendRuntimeMessage({
      type: MESSAGE_TYPES.SAVE_INSPIRATION,
      payload: {
        category: chosenCategory,
        type: inferTypeFromUrl(activePinterestTab.url),
        title: (activePinterestTab.title || '').replace(/\s*\|\s*Pinterest.*$/i, '').trim(),
        pinterest_url: activePinterestTab.url,
      },
    });
    tabActionBtn.classList.remove('is-loading');
    if (result.ok) {
      saveCategorySelect.value = '';
    }
    await refreshFromStorage();
    setStatus(result.message || (result.ok ? 'Salvo no Nosso Voto!' : 'Erro ao salvar.'), !result.ok);
  });

  if (typeof chrome !== 'undefined' && chrome.storage && chrome.storage.onChanged) {
    chrome.storage.onChanged.addListener((_changes, areaName) => {
      if (areaName === 'local') {
        refreshFromStorage();
      }
    });
  }

  async function init() {
    activePinterestTab = await getActiveTab();
    await refreshFromStorage();
    await triggerSync(false);
  }

  init();
})();
