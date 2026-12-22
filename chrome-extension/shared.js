((root) => {
  const APP_URL = 'http://localhost:8000';

  const DEFAULT_CATEGORIES = [
    { key: 'decoracao', label: 'Decoração' },
    { key: 'maquiagem', label: 'Maquiagem' },
    { key: 'penteado', label: 'Penteado' },
    { key: 'fotografia', label: 'Fotografia' },
    { key: 'vestido_trajes', label: 'Vestido & Trajes' },
    { key: 'convites_papelaria', label: 'Convites & Papelaria' },
    { key: 'buque_flores', label: 'Buquê & Flores' },
    { key: 'lembrancinhas_mimos', label: 'Lembrancinhas & Mimos' },
    { key: 'cerimonia_espaco', label: 'Cerimônia & Espaço' },
    { key: 'aliancas_acessorios', label: 'Alianças & Acessórios' },
  ];

  const RESERVED_BOARD_SEGMENTS = new Set([
    'pin',
    'search',
    'ideas',
    'today',
    'explore',
    'settings',
    'business',
    'login',
    'logout',
    'signup',
    'join',
    'about',
    'categories',
    'topics',
    'videos',
    'watch',
    'homefeed',
    'notifications',
    'messages',
    'resource',
    '_',
  ]);

  const MESSAGE_TYPES = {
    SYNC_SESSION: 'NV_SYNC_SESSION',
    SAVE_INSPIRATION: 'NV_SAVE_INSPIRATION',
    UPDATE_INSPIRATION: 'NV_UPDATE_INSPIRATION',
    REMOVE_INSPIRATION: 'NV_REMOVE_INSPIRATION',
    OPEN_URL: 'NV_OPEN_URL',
  };

  function formatCategoriesLabel(item, categories = DEFAULT_CATEGORIES) {
    if (!item || typeof item !== 'object') {
      return 'Inspirações';
    }

    if (typeof item.categories_label === 'string' && item.categories_label.trim() !== '') {
      return item.categories_label.trim();
    }

    let labels = [];

    if (Array.isArray(item.category_labels) && item.category_labels.length > 0) {
      labels = item.category_labels
        .filter((label) => typeof label === 'string' && label.trim() !== '')
        .map((label) => label.trim());
    } else if (Array.isArray(item.categories) && item.categories.length > 0) {
      const labelMap = new Map(
        (Array.isArray(categories) ? categories : DEFAULT_CATEGORIES)
          .filter((cat) => cat && typeof cat.key === 'string')
          .map((cat) => [cat.key, cat.label || cat.key]),
      );

      labels = item.categories
        .filter((slug) => typeof slug === 'string' && slug.trim() !== '')
        .map((slug) => labelMap.get(slug.trim()) || slug.trim());
    } else if (typeof item.category_label === 'string' && item.category_label.trim() !== '') {
      labels = [item.category_label.trim()];
    } else if (typeof item.category === 'string' && item.category.trim() !== '') {
      labels = [item.category.trim()];
    }

    if (labels.length === 0) {
      return 'Inspirações';
    }

    if (labels.length === 1) {
      return labels[0];
    }

    const last = labels[labels.length - 1];
    return `${labels.slice(0, -1).join(', ')} e ${last}`;
  }

  function cleanBaseUrl(rawUrl) {
    const trimmed = String(rawUrl || '').trim();
    if (!trimmed) {
      return APP_URL;
    }

    try {
      const parsed = new URL(trimmed);
      if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
        return APP_URL;
      }
      return `${parsed.origin}${parsed.pathname}`.replace(/\/+$/, '');
    } catch (_error) {
      return APP_URL;
    }
  }

  function isPinterestHost(hostname) {
    const host = String(hostname || '').toLowerCase();
    return /^(?:[a-z0-9-]+\.)*pinterest\.[a-z]{2,}(?:\.[a-z]{2})?$/i.test(host);
  }

  function isPinterestUrl(rawUrl) {
    try {
      const parsed = new URL(String(rawUrl || '').trim());
      if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
        return false;
      }
      return isPinterestHost(parsed.hostname) || parsed.hostname.toLowerCase() === 'pin.it';
    } catch (_error) {
      return false;
    }
  }

  function normalizePinterestKey(rawUrl) {
    const trimmed = String(rawUrl || '').trim();
    if (!trimmed) {
      return null;
    }

    let parsed;
    try {
      parsed = new URL(trimmed);
    } catch (_error) {
      return null;
    }

    if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
      return null;
    }

    const host = (parsed.hostname || '').toLowerCase();
    if (!host) {
      return null;
    }

    const path = parsed.pathname || '/';
    const pinMatch = path.match(/(?:^|\/)pin\/(\d+)(?:\/|$)/i);
    if (pinMatch) {
      return `pin:${pinMatch[1]}`;
    }

    if (isPinterestHost(host)) {
      const segments = path
        .replace(/^\/+|\/+$/g, '')
        .split('/')
        .filter((segment) => segment !== '');

      if (segments.length === 2) {
        const first = segments[0].toLowerCase();
        const second = segments[1].toLowerCase();

        if (!RESERVED_BOARD_SEGMENTS.has(first)) {
          return `board:${first}/${second}`;
        }
      }
    }

    const cleanPath = path.replace(/\/+$/, '');
    return `url:${host}${cleanPath}`.toLowerCase();
  }

  function inferTypeFromUrl(rawUrl) {
    const trimmed = String(rawUrl || '').trim();
    if (!trimmed) {
      return 'pin';
    }

    let parsed;
    try {
      parsed = new URL(trimmed);
    } catch (_error) {
      return 'pin';
    }

    const host = (parsed.hostname || '').toLowerCase();
    const path = (parsed.pathname || '').replace(/^\/+|\/+$/g, '');

    if (!host || host.includes('pin.it')) {
      return 'pin';
    }

    if (host.includes('pinterest.') && !/(^|\/)pin(\/|$)/i.test(path) && path.includes('/')) {
      return 'board';
    }

    return 'pin';
  }

  function escapeHtml(text) {
    return String(text || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  const exported = {
    APP_URL,
    DEFAULT_CATEGORIES,
    RESERVED_BOARD_SEGMENTS,
    MESSAGE_TYPES,
    cleanBaseUrl,
    isPinterestHost,
    isPinterestUrl,
    normalizePinterestKey,
    inferTypeFromUrl,
    formatCategoriesLabel,
    escapeHtml,
  };

  root.NossoVotoShared = exported;

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = exported;
  }
})(typeof globalThis !== 'undefined' ? globalThis : self);

