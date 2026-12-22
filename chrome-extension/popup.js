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
    formatCategoriesLabel,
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
  const saveCategoriesGrid = document.getElementById('save-categories-grid');
  const saveCategoriesCount = document.getElementById('save-categories-count');
  const tabActionBtn = document.getElementById('tab-action-btn');
  const tabRemoveBtn = document.getElementById('tab-remove-btn');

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
  let selectedCategories = new Set();
  let lastRenderedSavedKey = null;
  let lastRenderedCategoriesSignature = '';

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
          resolve({ ok: false, message: 'Não foi possível falar com a extensão. Recarregue a página e tente novamente.' });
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

  function getItemCategories(saved) {
    if (!saved || typeof saved !== 'object') {
      return [];
    }
    if (Array.isArray(saved.categories) && saved.categories.length > 0) {
      return saved.categories.filter((slug) => typeof slug === 'string' && slug.trim() !== '');
    }
    if (typeof saved.category === 'string' && saved.category.trim() !== '') {
      return [saved.category.trim()];
    }
    return [];
  }

  function syncCategorySelectionUI() {
    const count = selectedCategories.size;
    const buttons = Array.from(saveCategoriesGrid.querySelectorAll('.cat-chip'));

    buttons.forEach((btn) => {
      const isActive = selectedCategories.has(btn.dataset.category);
      btn.classList.toggle('is-active', isActive);
      btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
    });

    if (saveCategoriesCount) {
      saveCategoriesCount.textContent = count === 1 ? '1 selecionada' : `${count} selecionadas`;
    }

    if (tabActionBtn.dataset.mode === 'update') {
      tabActionBtn.textContent = 'Atualizar Categorias';
      tabActionBtn.disabled = count === 0;
    } else {
      tabActionBtn.textContent = count > 1
        ? `Salvar em ${count} áreas`
        : 'Salvar Página Atual do Pinterest';
      tabActionBtn.disabled = count === 0;
    }
  }

  function populateCategories(categories) {
    const list = Array.isArray(categories) && categories.length > 0 ? categories : DEFAULT_CATEGORIES;
    saveCategoriesGrid.innerHTML = '';

    for (const cat of list) {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'cat-chip';
      button.dataset.category = cat.key;
      button.textContent = cat.label;
      button.setAttribute('aria-pressed', 'false');
      button.addEventListener('click', () => {
        if (selectedCategories.has(cat.key)) {
          selectedCategories.delete(cat.key);
        } else {
          selectedCategories.add(cat.key);
        }
        syncCategorySelectionUI();
        if (statusEl.classList.contains('is-error')) {
          setStatus('');
        }
      });
      saveCategoriesGrid.appendChild(button);
    }

    const validKeys = new Set(list.map((cat) => cat.key));
    selectedCategories = new Set(
      Array.from(selectedCategories).filter((slug) => validKeys.has(slug)),
    );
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
    const savedCategories = getItemCategories(saved);
    const savedSignature = `${key || ''}:${saved ? savedCategories.join(',') : ''}`;

    tabActionBox.classList.remove('hidden');
    saveCategoryWrapper.classList.remove('hidden');

    if (saved) {
      if (lastRenderedSavedKey !== key || lastRenderedCategoriesSignature !== savedSignature) {
        selectedCategories = new Set(savedCategories);
        lastRenderedSavedKey = key;
        lastRenderedCategoriesSignature = savedSignature;
      }

      const categoriesLabel = formatCategoriesLabel(saved, state.categories);
      tabContextLabelEl.textContent = `Esta página já está salva em ${categoriesLabel}.`;
      tabActionBtn.className = 'btn-primary';
      tabActionBtn.dataset.mode = 'update';
      tabActionBtn.dataset.savedId = String(saved.id);
      tabActionBtn.dataset.savedKey = key || '';

      tabRemoveBtn.classList.remove('hidden');
      tabRemoveBtn.dataset.savedId = String(saved.id);
      tabRemoveBtn.dataset.savedKey = key || '';
      tabRemoveBtn.disabled = false;
    } else {
      if (lastRenderedSavedKey !== null) {
        selectedCategories = new Set();
        lastRenderedSavedKey = null;
        lastRenderedCategoriesSignature = '';
      }

      tabContextLabelEl.textContent = 'Referência ou pasta do Pinterest detectada nesta aba.';
      tabActionBtn.className = 'btn-primary';
      tabActionBtn.dataset.mode = 'save';
      delete tabActionBtn.dataset.savedId;
      delete tabActionBtn.dataset.savedKey;

      tabRemoveBtn.classList.add('hidden');
      delete tabRemoveBtn.dataset.savedId;
      delete tabRemoveBtn.dataset.savedKey;
    }

    syncCategorySelectionUI();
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
    setStatus(showFeedback ? 'Atualizando informações do Nosso Voto...' : '');
    const result = await sendRuntimeMessage({ type: MESSAGE_TYPES.SYNC_SESSION, force: true });
    await refreshFromStorage();

    if (showFeedback) {
      if (result.ok) {
        setStatus('Conta e inspirações atualizadas.');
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

  tabRemoveBtn.addEventListener('click', async () => {
    const savedId = Number(tabRemoveBtn.dataset.savedId);
    const savedKey = tabRemoveBtn.dataset.savedKey;

    if (!Number.isInteger(savedId) || savedId <= 0) {
      return;
    }

    tabRemoveBtn.classList.add('is-loading');
    tabRemoveBtn.disabled = true;
    tabActionBtn.disabled = true;

    const result = await sendRuntimeMessage({
      type: MESSAGE_TYPES.REMOVE_INSPIRATION,
      payload: {
        id: savedId,
        key: savedKey,
      },
    });

    tabRemoveBtn.classList.remove('is-loading');
    await refreshFromStorage();
    setStatus(result.message || (result.ok ? 'Removido!' : 'Erro ao remover.'), !result.ok);
  });

  tabActionBtn.addEventListener('click', async () => {
    if (!activePinterestTab || !isPinterestUrl(activePinterestTab.url)) {
      setStatus('Abra uma referência ou pasta do Pinterest nesta aba.', true);
      return;
    }

    const mode = tabActionBtn.dataset.mode;
    const chosenCategories = Array.from(selectedCategories);

    if (chosenCategories.length === 0) {
      setStatus('Escolha pelo menos uma categoria.', true);
      return;
    }

    tabActionBtn.classList.add('is-loading');
    tabActionBtn.disabled = true;
    tabRemoveBtn.disabled = true;

    if (mode === 'update') {
      const result = await sendRuntimeMessage({
        type: MESSAGE_TYPES.UPDATE_INSPIRATION,
        payload: {
          id: Number(tabActionBtn.dataset.savedId),
          key: tabActionBtn.dataset.savedKey,
          categories: chosenCategories,
        },
      });
      tabActionBtn.classList.remove('is-loading');
      await refreshFromStorage();
      setStatus(result.message || (result.ok ? 'Categorias atualizadas!' : 'Erro ao atualizar.'), !result.ok);
      return;
    }

    const result = await sendRuntimeMessage({
      type: MESSAGE_TYPES.SAVE_INSPIRATION,
      payload: {
        categories: chosenCategories,
        type: inferTypeFromUrl(activePinterestTab.url),
        title: (activePinterestTab.title || '').replace(/\s*\|\s*Pinterest.*$/i, '').trim(),
        pinterest_url: activePinterestTab.url,
      },
    });
    tabActionBtn.classList.remove('is-loading');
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
