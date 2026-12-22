(() => {
  const Shared = globalThis.NossoVotoShared;
  if (!Shared) {
    return;
  }

  const {
    APP_URL,
    DEFAULT_CATEGORIES,
    MESSAGE_TYPES,
    normalizePinterestKey,
    inferTypeFromUrl,
    formatCategoriesLabel,
    escapeHtml,
  } = Shared;

  const BUTTON_CLASS = 'nv-pinterest-save-btn';
  const HOST_CLASS = 'nv-pin-host';
  const SYNC_COOLDOWN_MS = 5000;

  let currentState = {
    categories: DEFAULT_CATEGORIES,
    authState: {
      authenticated: false,
      canUseExtension: false,
      loginUrl: `${APP_URL}/login`,
    },
    savedItems: {},
  };

  let lastSyncAttempt = 0;
  let rafScheduled = false;
  let toastTimer = null;

  function sendRuntimeMessage(message) {
    return new Promise((resolve) => {
      if (typeof chrome === 'undefined' || !chrome.runtime || !chrome.runtime.sendMessage) {
        resolve({ ok: false, message: 'Extensão indisponível neste contexto.' });
        return;
      }

      chrome.runtime.sendMessage(message, (response) => {
        if (chrome.runtime.lastError) {
          resolve({ ok: false, message: 'Não foi possível falar com a extensão. Recarregue a página e tente novamente.' });
          return;
        }
        resolve(response || { ok: false, message: 'Não foi possível falar com a extensão. Recarregue a página e tente novamente.' });
      });
    });
  }

  function hydrateStateFromStorage() {
    return new Promise((resolve) => {
      if (typeof chrome === 'undefined' || !chrome.storage || !chrome.storage.local) {
        resolve(currentState);
        return;
      }

      chrome.storage.local.get(
        ['categories', 'authState', 'savedItems'],
        (result) => {
          currentState = {
            categories: Array.isArray(result.categories) && result.categories.length > 0
              ? result.categories
              : DEFAULT_CATEGORIES,
            authState: result.authState || currentState.authState,
            savedItems: result.savedItems || {},
          };
          resolve(currentState);
        },
      );
    });
  }

  function showToast(message, isError = false) {
    let toast = document.getElementById('nv-floating-toast');
    if (!toast) {
      toast = document.createElement('div');
      toast.id = 'nv-floating-toast';
      toast.className = 'nv-toast';
      toast.setAttribute('role', 'status');
      document.body.appendChild(toast);
    }

    toast.textContent = message;
    toast.classList.toggle('is-error', Boolean(isError));
    toast.classList.add('is-visible');

    if (toastTimer) {
      clearTimeout(toastTimer);
    }

    toastTimer = setTimeout(() => {
      toast.classList.remove('is-visible');
    }, 3000);
  }

  function requestSessionSync(force = false) {
    const now = Date.now();
    if (!force && now - lastSyncAttempt < SYNC_COOLDOWN_MS) {
      return Promise.resolve();
    }

    lastSyncAttempt = now;
    return sendRuntimeMessage({ type: MESSAGE_TYPES.SYNC_SESSION, force });
  }

  function getSavedItemForKey(key) {
    if (!key || !currentState.savedItems) {
      return null;
    }
    return currentState.savedItems[key] || null;
  }

  function extractPinMetadata(container) {
    const linkEl = container.matches('a[href*="/pin/"]')
      ? container
      : container.querySelector('a[href*="/pin/"]');

    const rawHref = linkEl ? linkEl.getAttribute('href') : window.location.pathname;
    const pinterestUrl = rawHref && rawHref.startsWith('http')
      ? rawHref
      : new URL(rawHref || window.location.href, window.location.origin).toString();

    const imgEl = container.querySelector('img[src]');
    const imageUrl = imgEl ? imgEl.src : null;
    const rawTitle = (imgEl && imgEl.alt) || (linkEl && linkEl.getAttribute('aria-label')) || document.title || '';

    return {
      pinterest_url: pinterestUrl,
      image_url: imageUrl,
      title: rawTitle.replace(/\s*\|\s*Pinterest.*$/i, '').trim(),
      type: inferTypeFromUrl(pinterestUrl),
      key: normalizePinterestKey(pinterestUrl),
    };
  }

  function applyButtonState(button, pinKey) {
    if (!button) {
      return;
    }

    const saved = getSavedItemForKey(pinKey);
    button.dataset.pinKey = pinKey || '';

    if (saved) {
      button.classList.add('is-saved');
      button.textContent = '✓ Salvo • Remover';
      const categoriesLabel = formatCategoriesLabel(saved, currentState.categories);
      button.title = `Salvo em ${categoriesLabel} — clique para remover do Nosso Voto`;
    } else {
      button.classList.remove('is-saved');
      button.textContent = 'Salvar no Nosso Voto';
      button.title = 'Salvar na sua pasta de inspirações do Nosso Voto';
    }
  }

  function removeExistingPopover() {
    const existing = document.getElementById('nv-clip-popover');
    if (existing) {
      existing.remove();
    }
  }

  async function handleOneClickRemove(savedItem, button) {
    if (!savedItem || !savedItem.id) {
      return;
    }

    button.disabled = true;
    const previousText = button.textContent;
    button.textContent = 'Removendo...';

    const response = await sendRuntimeMessage({
      type: MESSAGE_TYPES.REMOVE_INSPIRATION,
      payload: {
        id: savedItem.id,
        key: savedItem.key,
      },
    });

    button.disabled = false;

    if (response.ok) {
      await hydrateStateFromStorage();
      syncAllVisibleButtons();
      showToast(response.message || 'Inspiração removida do Nosso Voto.');
      return;
    }

    button.textContent = previousText;
    if (response.needsAuth) {
      showToast('Você está desconectado. Clique em "Entrar no Nosso Voto".', true);
      openClipPopover({ pinterest_url: savedItem.pinterest_url, title: savedItem.title }, button);
      return;
    }

    showToast(response.message || 'Não foi possível remover a inspiração.', true);
  }

  function openClipPopover(pinData, sourceButton) {
    removeExistingPopover();

    const authState = currentState.authState || {};
    const popover = document.createElement('div');
    popover.id = 'nv-clip-popover';
    popover.className = 'nv-clip-popover';

    if (!authState.authenticated) {
      const loginUrl = authState.loginUrl || `${APP_URL}/login`;
      popover.innerHTML = `
        <div class="nv-clip-popover-header">
          <p class="nv-clip-popover-title">Conectar ao Nosso Voto</p>
          <button type="button" class="nv-clip-close" aria-label="Fechar">×</button>
        </div>
        <p class="nv-clip-notice">
          Entre na sua conta do Nosso Voto neste navegador para salvar e organizar referências direto nas suas inspirações.
        </p>
        <button type="button" class="nv-clip-submit" id="nv-login-cta">Entrar no Nosso Voto</button>
        <button type="button" class="nv-clip-secondary-btn" id="nv-resync-cta">Já entrei — Atualizar</button>
        <div class="nv-clip-status" id="nv-clip-status"></div>
      `;

      document.body.appendChild(popover);
      popover.querySelector('.nv-clip-close').addEventListener('click', removeExistingPopover);
      popover.querySelector('#nv-login-cta').addEventListener('click', () => {
        sendRuntimeMessage({ type: MESSAGE_TYPES.OPEN_URL, url: loginUrl });
      });
      popover.querySelector('#nv-resync-cta').addEventListener('click', async () => {
        const statusEl = popover.querySelector('#nv-clip-status');
        statusEl.className = 'nv-clip-status';
        statusEl.textContent = 'Verificando conta...';
        await requestSessionSync(true);
        await hydrateStateFromStorage();
        if (currentState.authState && currentState.authState.authenticated) {
          openClipPopover(pinData, sourceButton);
        } else {
          statusEl.className = 'nv-clip-status is-error';
          statusEl.textContent = 'Conta ainda não detectada. Conclua o acesso na aba aberta.';
        }
      });
      return;
    }

    if (!authState.canUseExtension) {
      popover.innerHTML = `
        <div class="nv-clip-popover-header">
          <p class="nv-clip-popover-title">Conta de Fornecedor</p>
          <button type="button" class="nv-clip-close" aria-label="Fechar">×</button>
        </div>
        <p class="nv-clip-notice">
          Você está conectado como fornecedor. A extensão do Pinterest é exclusiva para contas de noivos e planejamento do casamento.
        </p>
        <button type="button" class="nv-clip-secondary-btn" id="nv-open-panel-cta">Ir para o Nosso Voto</button>
      `;

      document.body.appendChild(popover);
      popover.querySelector('.nv-clip-close').addEventListener('click', removeExistingPopover);
      popover.querySelector('#nv-open-panel-cta').addEventListener('click', () => {
        sendRuntimeMessage({ type: MESSAGE_TYPES.OPEN_URL, url: APP_URL });
      });
      return;
    }

    const categories = currentState.categories || DEFAULT_CATEGORIES;
    const selectedCategories = new Set();

    const categoryButtonsHtml = categories.map((cat) => (
      `<button type="button" class="nv-clip-cat-btn" data-category="${escapeHtml(cat.key)}" aria-pressed="false">${escapeHtml(cat.label)}</button>`
    )).join('');

    popover.innerHTML = `
      <div class="nv-clip-popover-header">
        <p class="nv-clip-popover-title">Salvar no Nosso Voto</p>
        <button type="button" class="nv-clip-close" aria-label="Fechar">×</button>
      </div>
      <div class="nv-clip-label-row">
        <label class="nv-clip-label">Escolha uma ou mais categorias</label>
        <span class="nv-clip-count" id="nv-clip-count">0 selecionadas</span>
      </div>
      <div class="nv-clip-categories" role="group" aria-label="Categorias da inspiração">
        ${categoryButtonsHtml}
      </div>
      <label class="nv-clip-label" for="nv-clip-title">Título</label>
      <input id="nv-clip-title" class="nv-clip-input" type="text" placeholder="Título da referência">
      <label class="nv-clip-label" for="nv-clip-notes">Nota da noiva (opcional)</label>
      <textarea id="nv-clip-notes" class="nv-clip-textarea" rows="2" placeholder="Ex.: Referência de paleta ou detalhe..."></textarea>
      <button type="button" class="nv-clip-submit" disabled>Salvar Inspiração</button>
      <div class="nv-clip-status" id="nv-clip-status"></div>
    `;

    document.body.appendChild(popover);

    const titleInput = popover.querySelector('#nv-clip-title');
    const notesInput = popover.querySelector('#nv-clip-notes');
    const statusEl = popover.querySelector('#nv-clip-status');
    const countEl = popover.querySelector('#nv-clip-count');
    const submitBtn = popover.querySelector('.nv-clip-submit');
    const closeBtn = popover.querySelector('.nv-clip-close');
    const catButtons = Array.from(popover.querySelectorAll('.nv-clip-cat-btn'));

    titleInput.value = pinData.title || '';

    const updateActiveCategories = () => {
      const count = selectedCategories.size;
      catButtons.forEach((btn) => {
        const isActive = selectedCategories.has(btn.dataset.category);
        btn.classList.toggle('is-active', isActive);
        btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
      });
      countEl.textContent = count === 1 ? '1 selecionada' : `${count} selecionadas`;
      submitBtn.disabled = count === 0;
      submitBtn.textContent = count > 1 ? `Salvar em ${count} áreas` : 'Salvar Inspiração';
    };

    updateActiveCategories();

    catButtons.forEach((btn) => {
      btn.addEventListener('click', () => {
        const catKey = btn.dataset.category;
        if (selectedCategories.has(catKey)) {
          selectedCategories.delete(catKey);
        } else {
          selectedCategories.add(catKey);
        }
        statusEl.className = 'nv-clip-status';
        statusEl.textContent = '';
        updateActiveCategories();
      });
    });

    closeBtn.addEventListener('click', removeExistingPopover);

    submitBtn.addEventListener('click', async () => {
      const chosenCategories = Array.from(selectedCategories);
      if (chosenCategories.length === 0) {
        statusEl.className = 'nv-clip-status is-error';
        statusEl.textContent = 'Escolha pelo menos uma categoria antes de salvar.';
        return;
      }

      submitBtn.disabled = true;
      submitBtn.textContent = 'Salvando...';
      statusEl.className = 'nv-clip-status';
      statusEl.textContent = '';

      const result = await sendRuntimeMessage({
        type: MESSAGE_TYPES.SAVE_INSPIRATION,
        payload: {
          categories: chosenCategories,
          type: pinData.type,
          title: titleInput.value.trim(),
          pinterest_url: pinData.pinterest_url,
          image_url: pinData.image_url,
          bride_notes: notesInput.value.trim(),
        },
      });

      updateActiveCategories();

      if (result.ok) {
        await hydrateStateFromStorage();
        syncAllVisibleButtons();
        showToast(result.message || 'Inspiração salva no Nosso Voto!');
        removeExistingPopover();
        return;
      }

      if (result.needsAuth) {
        await hydrateStateFromStorage();
        openClipPopover(pinData, sourceButton);
        return;
      }

      statusEl.className = 'nv-clip-status is-error';
      statusEl.textContent = result.message || 'Erro ao salvar inspiração.';
    });
  }

  function findDirectPinButton(pinEl) {
    return Array.from(pinEl.children).find((child) => child.classList && child.classList.contains(BUTTON_CLASS)) || null;
  }

  function injectOrSyncPin(pinEl) {
    if (!pinEl) {
      return;
    }

    const existingBtn = findDirectPinButton(pinEl);
    if (existingBtn) {
      const metadata = extractPinMetadata(pinEl);
      applyButtonState(existingBtn, metadata.key);
      return;
    }

    if (pinEl.closest(`.${HOST_CLASS}`)) {
      return;
    }

    const link = pinEl.querySelector('a[href*="/pin/"]');
    const img = pinEl.querySelector('img');
    if (!link && !img) {
      return;
    }

    pinEl.dataset.nvButtonInjected = 'true';
    pinEl.classList.add(HOST_CLASS);

    const button = document.createElement('button');
    button.type = 'button';
    button.className = BUTTON_CLASS;

    const initialMeta = extractPinMetadata(pinEl);
    applyButtonState(button, initialMeta.key);

    button.addEventListener('click', (event) => {
      event.preventDefault();
      event.stopPropagation();

      const metadata = extractPinMetadata(pinEl);
      const saved = getSavedItemForKey(metadata.key);

      if (saved) {
        handleOneClickRemove(saved, button);
        return;
      }

      openClipPopover(metadata, button);
    });

    pinEl.appendChild(button);
  }

  function syncAllVisibleButtons() {
    document.querySelectorAll(`.${HOST_CLASS}`).forEach((pinEl) => {
      const button = findDirectPinButton(pinEl);
      if (button) {
        const metadata = extractPinMetadata(pinEl);
        applyButtonState(button, metadata.key);
      }
    });
  }

  function scanAndSyncPins() {
    const pinSelectors = [
      '[data-test-id="pin"]',
      '[data-test-id="pinWrapper"]',
      'div[data-grid-item]',
    ];

    document.querySelectorAll(pinSelectors.join(',')).forEach(injectOrSyncPin);

    if (/\/pin\//i.test(window.location.pathname)) {
      const closeup = document.querySelector('[data-test-id="closeup-image"], [data-test-id="pin-closeup-image"]');
      if (closeup && closeup.parentElement) {
        injectOrSyncPin(closeup.parentElement);
      }
    }
  }

  function scheduleScan() {
    if (rafScheduled) {
      return;
    }
    rafScheduled = true;
    requestAnimationFrame(() => {
      rafScheduled = false;
      scanAndSyncPins();
    });
  }

  async function init() {
    await hydrateStateFromStorage();
    scanAndSyncPins();
    await requestSessionSync(true);
    await hydrateStateFromStorage();
    syncAllVisibleButtons();

    if (typeof chrome !== 'undefined' && chrome.storage && chrome.storage.onChanged) {
      chrome.storage.onChanged.addListener((changes, areaName) => {
        if (areaName !== 'local') {
          return;
        }

        if (changes.categories && Array.isArray(changes.categories.newValue)) {
          currentState.categories = changes.categories.newValue;
        }
        if (changes.authState && changes.authState.newValue) {
          currentState.authState = changes.authState.newValue;
        }
        if (changes.savedItems) {
          currentState.savedItems = changes.savedItems.newValue || {};
          syncAllVisibleButtons();
        }
      });
    }

    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'visible') {
        requestSessionSync(false);
      }
    });

    window.addEventListener('focus', () => {
      requestSessionSync(false);
    });

    const observer = new MutationObserver(() => {
      scheduleScan();
    });

    if (document.body) {
      observer.observe(document.body, { childList: true, subtree: true });
    }
  }

  init();
})();
