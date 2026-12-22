importScripts('shared.js');

const Shared = globalThis.NossoVotoShared;
const {
  APP_URL,
  DEFAULT_CATEGORIES,
  MESSAGE_TYPES,
  cleanBaseUrl,
  normalizePinterestKey,
} = Shared;

const BASE_URL = cleanBaseUrl(APP_URL);
const SESSION_PATH = '/api/extension/session';
const INSPIRATIONS_PATH = '/api/extension/inspirations';

let inFlightSync = null;

function storageLocalGet(keys) {
  return new Promise((resolve) => {
    chrome.storage.local.get(keys, (result) => resolve(result || {}));
  });
}

function storageLocalSet(payload) {
  return new Promise((resolve) => {
    chrome.storage.local.set(payload, () => resolve());
  });
}

function storageRemoveLegacyKeys() {
  const legacyKeys = ['apiToken', 'baseUrl', 'defaultCategory'];
  const tasks = [
    new Promise((resolve) => chrome.storage.local.remove(legacyKeys, resolve)),
  ];

  if (chrome.storage.sync) {
    tasks.push(new Promise((resolve) => chrome.storage.sync.remove(legacyKeys, resolve)));
  }

  return Promise.all(tasks);
}

function buildSavedItemsMap(items) {
  const map = {};

  if (!Array.isArray(items)) {
    return map;
  }

  for (const item of items) {
    if (!item || typeof item !== 'object') {
      continue;
    }
    const key = item.key || normalizePinterestKey(item.pinterest_url);
    if (!key) {
      continue;
    }
    map[key] = {
      ...item,
      key,
    };
  }

  return map;
}

function normalizeCategories(rawCategories) {
  if (!Array.isArray(rawCategories) || rawCategories.length === 0) {
    return DEFAULT_CATEGORIES;
  }

  const valid = rawCategories.filter((cat) => cat && typeof cat.key === 'string' && typeof cat.label === 'string');
  return valid.length > 0 ? valid : DEFAULT_CATEGORIES;
}

async function getAuthState() {
  const local = await storageLocalGet(['authState']);
  return local.authState || null;
}

async function syncSession({ force = false } = {}) {
  if (inFlightSync && !force) {
    return inFlightSync;
  }

  const runner = (async () => {
    const sessionUrl = `${BASE_URL}${SESSION_PATH}`;

    try {
      const response = await fetch(sessionUrl, {
        method: 'GET',
        credentials: 'include',
        cache: 'no-store',
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
      });

      if (!response.ok) {
        throw new Error('request_failed');
      }

      const data = await response.json();
      const authState = {
        authenticated: Boolean(data.authenticated),
        canUseExtension: Boolean(data.can_use_extension),
        user: data.user || null,
        csrfToken: typeof data.csrf_token === 'string' ? data.csrf_token : '',
        loginUrl: data.login_url || `${BASE_URL}/login`,
        inspirationsUrl: data.inspirations_url || `${BASE_URL}/inspiracoes`,
        lastSyncedAt: Date.now(),
        error: null,
      };

      const categories = normalizeCategories(data.categories);
      const savedItems = authState.authenticated && authState.canUseExtension
        ? buildSavedItemsMap(data.items)
        : {};

      await storageLocalSet({
        authState,
        categories,
        savedItems,
      });

      return { ok: true, authState, categories, savedItems };
    } catch (error) {
      const previous = await storageLocalGet(['categories', 'savedItems']);
      const authState = {
        authenticated: false,
        canUseExtension: false,
        user: null,
        csrfToken: '',
        loginUrl: `${BASE_URL}/login`,
        inspirationsUrl: `${BASE_URL}/inspiracoes`,
        lastSyncedAt: Date.now(),
        error: 'Não foi possível conectar ao Nosso Voto. Tente novamente.',
      };

      await storageLocalSet({
        authState,
        categories: normalizeCategories(previous.categories),
        savedItems: previous.savedItems || {},
      });

      return {
        ok: false,
        error: authState.error,
        authState,
        categories: normalizeCategories(previous.categories),
        savedItems: previous.savedItems || {},
      };
    } finally {
      if (inFlightSync === runner) {
        inFlightSync = null;
      }
    }
  })();

  inFlightSync = runner;
  return runner;
}

async function fetchWithCsrfRetry(path, options = {}, hasRetried = false) {
  let authState = await getAuthState();

  if (!authState || !authState.csrfToken) {
    const syncResult = await syncSession({ force: true });
    authState = syncResult.authState;
  }

  const headers = {
    Accept: 'application/json',
    'Content-Type': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
    ...(options.headers || {}),
  };

  if (authState && authState.csrfToken) {
    headers['X-CSRF-TOKEN'] = authState.csrfToken;
  }

  const response = await fetch(`${BASE_URL}${path}`, {
    ...options,
    credentials: 'include',
    headers,
  });

  if (response.status === 419 && !hasRetried) {
    await syncSession({ force: true });
    return fetchWithCsrfRetry(path, options, true);
  }

  return response;
}

async function saveInspiration(payload) {
  try {
    const response = await fetchWithCsrfRetry(INSPIRATIONS_PATH, {
      method: 'POST',
      body: JSON.stringify(payload || {}),
    });

    const body = await response.json().catch(() => ({}));

    if (response.status === 401) {
      await syncSession({ force: true });
      return {
        ok: false,
        needsAuth: true,
        loginUrl: body.login_url || `${BASE_URL}/login`,
        message: body.message || 'Faça login no Nosso Voto para salvar inspirações.',
      };
    }

    if (response.status === 403) {
      await syncSession({ force: true });
      return {
        ok: false,
        forbidden: true,
        message: body.message || 'Apenas contas de noivos podem salvar inspirações pela extensão.',
      };
    }

    if (!response.ok) {
      return {
        ok: false,
        message: body.message || 'Não foi possível salvar agora. Tente novamente.',
        errors: body.errors || null,
      };
    }

    const item = body.data || null;
    if (item) {
      const key = item.key || normalizePinterestKey(item.pinterest_url);
      if (key) {
        const stored = await storageLocalGet(['savedItems']);
        const savedItems = { ...(stored.savedItems || {}) };
        savedItems[key] = { ...item, key };
        await storageLocalSet({ savedItems });
      }
    }

    return {
      ok: true,
      alreadySaved: Boolean(body.already_saved),
      message: body.message || 'Inspiração salva com sucesso no Nosso Voto.',
      data: item,
    };
  } catch (_error) {
    return {
      ok: false,
      message: 'Não foi possível conectar ao Nosso Voto. Verifique sua internet e tente novamente.',
    };
  }
}

async function updateInspiration({ id, key, categories }) {
  const numericId = Number(id);
  const resolvedKey = key || null;
  const normalizedCategories = Array.isArray(categories)
    ? categories.filter((slug) => typeof slug === 'string' && slug.trim() !== '')
    : [];

  if (!Number.isInteger(numericId) || numericId <= 0) {
    return {
      ok: false,
      message: 'Identificador inválido para atualização.',
    };
  }

  if (normalizedCategories.length === 0) {
    return {
      ok: false,
      message: 'Escolha pelo menos uma categoria.',
    };
  }

  try {
    const response = await fetchWithCsrfRetry(`${INSPIRATIONS_PATH}/${numericId}`, {
      method: 'PATCH',
      body: JSON.stringify({ categories: normalizedCategories }),
    });

    const body = await response.json().catch(() => ({}));

    if (response.status === 401) {
      await syncSession({ force: true });
      return {
        ok: false,
        needsAuth: true,
        loginUrl: body.login_url || `${BASE_URL}/login`,
        message: body.message || 'Faça login no Nosso Voto para atualizar inspirações.',
      };
    }

    if (response.status === 403) {
      await syncSession({ force: true });
      return {
        ok: false,
        forbidden: true,
        message: body.message || 'Apenas contas de noivos podem atualizar inspirações pela extensão.',
      };
    }

    if (!response.ok) {
      return {
        ok: false,
        message: body.message || 'Não foi possível atualizar as categorias agora. Tente novamente.',
        errors: body.errors || null,
      };
    }

    const item = body.data || null;
    if (item) {
      const targetKey = item.key || resolvedKey || normalizePinterestKey(item.pinterest_url);
      if (targetKey) {
        const stored = await storageLocalGet(['savedItems']);
        const savedItems = { ...(stored.savedItems || {}) };
        savedItems[targetKey] = { ...item, key: targetKey };
        await storageLocalSet({ savedItems });
      }
    }

    return {
      ok: true,
      message: body.message || 'Categorias atualizadas com sucesso.',
      data: item,
    };
  } catch (_error) {
    return {
      ok: false,
      message: 'Não foi possível conectar ao Nosso Voto. Verifique sua internet e tente novamente.',
    };
  }
}

async function removeInspiration({ id, key }) {
  const numericId = Number(id);
  const resolvedKey = key || null;

  if (!Number.isInteger(numericId) || numericId <= 0) {
    return {
      ok: false,
      message: 'Identificador inválido para remoção.',
    };
  }

  try {
    const response = await fetchWithCsrfRetry(`${INSPIRATIONS_PATH}/${numericId}`, {
      method: 'DELETE',
    });

    const body = await response.json().catch(() => ({}));

    if (response.status === 401) {
      await syncSession({ force: true });
      return {
        ok: false,
        needsAuth: true,
        loginUrl: body.login_url || `${BASE_URL}/login`,
        message: body.message || 'Faça login no Nosso Voto para remover inspirações.',
      };
    }

    if (response.status === 403) {
      await syncSession({ force: true });
      return {
        ok: false,
        forbidden: true,
        message: body.message || 'Apenas contas de noivos podem remover inspirações pela extensão.',
      };
    }

    if (response.status === 404 || response.ok) {
      const stored = await storageLocalGet(['savedItems']);
      const savedItems = { ...(stored.savedItems || {}) };
      const targetKey = body.key || resolvedKey;

      if (targetKey && savedItems[targetKey]) {
        delete savedItems[targetKey];
      } else {
        for (const [entryKey, entryValue] of Object.entries(savedItems)) {
          if (entryValue && Number(entryValue.id) === numericId) {
            delete savedItems[entryKey];
          }
        }
      }

      await storageLocalSet({ savedItems });

      return {
        ok: true,
        alreadyRemoved: response.status === 404,
        id: numericId,
        key: targetKey,
        message: body.message || 'Inspiração removida do Nosso Voto.',
      };
    }

    return {
      ok: false,
      message: body.message || 'Não foi possível remover agora. Tente novamente.',
    };
  } catch (_error) {
    return {
      ok: false,
      message: 'Não foi possível conectar ao Nosso Voto. Verifique sua internet e tente novamente.',
    };
  }
}

function openExternalUrl(rawUrl) {
  try {
    const parsed = new URL(String(rawUrl || '').trim());
    if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
      return Promise.resolve({ ok: false, message: 'Link inválido.' });
    }

    return new Promise((resolve) => {
      chrome.tabs.create({ url: parsed.toString() }, () => {
        resolve({ ok: true, url: parsed.toString() });
      });
    });
  } catch (_error) {
    return Promise.resolve({ ok: false, message: 'Link inválido.' });
  }
}

chrome.runtime.onInstalled.addListener(async () => {
  await storageRemoveLegacyKeys();
  await syncSession({ force: true });
});

chrome.runtime.onStartup.addListener(() => {
  syncSession({ force: true });
});

chrome.tabs.onUpdated.addListener(async (_tabId, changeInfo, tab) => {
  if (changeInfo.status !== 'complete' || !tab || !tab.url) {
    return;
  }

  try {
    const tabOrigin = new URL(tab.url).origin;
    const baseOrigin = new URL(BASE_URL).origin;

    if (tabOrigin === baseOrigin) {
      await syncSession({ force: true });
    }
  } catch (_error) {
    // Ignore non-HTTP tabs (chrome://, about:, etc.)
  }
});

chrome.runtime.onMessage.addListener((message, _sender, sendResponse) => {
  if (!message || typeof message.type !== 'string') {
    return false;
  }

  (async () => {
    switch (message.type) {
      case MESSAGE_TYPES.SYNC_SESSION:
        return syncSession({ force: Boolean(message.force) });
      case MESSAGE_TYPES.SAVE_INSPIRATION:
        return saveInspiration(message.payload || {});
      case MESSAGE_TYPES.UPDATE_INSPIRATION:
        return updateInspiration(message.payload || {});
      case MESSAGE_TYPES.REMOVE_INSPIRATION:
        return removeInspiration(message.payload || {});
      case MESSAGE_TYPES.OPEN_URL:
        return openExternalUrl(message.url);
      default:
        return { ok: false, message: 'Ação desconhecida.' };
    }
  })()
    .then((result) => sendResponse(result))
    .catch(() => sendResponse({
      ok: false,
      message: 'Não foi possível concluir a ação. Recarregue a página e tente novamente.',
    }));

  return true;
});
