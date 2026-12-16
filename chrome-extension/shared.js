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
    REMOVE_INSPIRATION: 'NV_REMOVE_INSPIRATION',
    OPEN_URL: 'NV_OPEN_URL',
  };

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
    escapeHtml,
  };

  root.NossoVotoShared = exported;

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = exported;
  }
})(typeof globalThis !== 'undefined' ? globalThis : self);

