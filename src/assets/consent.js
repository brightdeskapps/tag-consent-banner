(() => {
  'use strict';

  const ui = document.getElementById('bd-cookie-ui');
  if (!ui) return;

  const config = JSON.parse(ui.dataset.bdConfig);
  const categories = ['analytics', 'marketing', 'preferences'];
  const banner = ui.querySelector('.bd-banner');
  const dialog = ui.querySelector('dialog');
  const inputs = [...dialog.querySelectorAll('[data-bd-category]')];
  let opener;
  let granted = {};
  let queue = Promise.resolve();
  const activated = new WeakSet();
  const activeCategories = new Set();

  function readChoice() {
    const value = document.cookie.split('; ').find(item => item.startsWith(config.cookie + '='));
    if (!value) return null;
    try {
      const choice = JSON.parse(decodeURIComponent(value.slice(config.cookie.length + 1)));
      return choice.version === config.version && categories.every(key => typeof choice.granted[key] === 'boolean')
        ? choice.granted : null;
    } catch {
      return null;
    }
  }

  function normalize(choice) {
    return Object.fromEntries(categories.map(key => [key, config.enabled.includes(key) && choice?.[key] === true]));
  }

  function googleUpdate() {
    if (!config.google || typeof window.gtag !== 'function') return;
    const state = key => granted[key] ? 'granted' : 'denied';
    window.gtag('consent', 'update', {
      analytics_storage: state('analytics'),
      ad_storage: state('marketing'),
      ad_user_data: state('marketing'),
      ad_personalization: state('marketing'),
      functionality_storage: state('preferences'),
      personalization_storage: state('preferences'),
      security_storage: 'granted'
    });
  }

  const providers = [
    {hosts: ['googletagmanager.com', 'google-analytics.com'], path: /^\/(?:gtag\/js|analytics\.js)$/, inline: /\bgtag\s*\(\s*['"](?:js|config|event)['"]/, categories: ['analytics']},
    {hosts: ['googletagmanager.com'], path: /^\/gtm\.js$/, inline: /googletagmanager\.com\/gtm\.js|['"]gtm\.start['"]/, categories: ['analytics', 'marketing']},
    {hosts: ['connect.facebook.net'], path: /\/fbevents\.js$/, inline: /connect\.facebook\.net\/|\bfbq\s*\(/, categories: ['marketing']},
    {hosts: ['static.hotjar.com', 'script.hotjar.com'], path: /./, inline: /(?:static|script)\.hotjar\.com\/|\b_hjSettings\b/, categories: ['analytics']},
    {hosts: ['www.clarity.ms'], path: /^\/tag\//, inline: /\bclarity\.ms\/tag\//, categories: ['analytics']},
    {hosts: ['snap.licdn.com'], path: /\/insight(?:\.min)?\.js$/, inline: /snap\.licdn\.com\/|\b_linkedin_partner_id\b/, categories: ['marketing']},
    {hosts: ['analytics.tiktok.com'], path: /^\/i18n\/pixel\//, inline: /analytics\.tiktok\.com\/i18n\/pixel\/|\bttq\.load\s*\(/, categories: ['marketing']}
  ];

  function autoCategories(node) {
    if (node.hasAttribute('src')) {
      try {
        const url = new URL(node.getAttribute('src'), document.baseURI);
        if (!['http:', 'https:'].includes(url.protocol)) return [];
        return providers.flatMap(provider => provider.path.test(url.pathname) &&
          provider.hosts.some(host => url.hostname === host || url.hostname.endsWith('.' + host)) ? provider.categories : []);
      } catch {
        return [];
      }
    }
    return providers.flatMap(provider => provider.inline.test(node.textContent) ? provider.categories : []);
  }

  function slots() {
    return [...document.querySelectorAll('script[type="text/plain"][data-consent], script[data-bd-auto][type="application/json"]')]
      .flatMap(slot => {
        if (!slot.hasAttribute('data-bd-auto')) return [{slot, node: slot, requires: [slot.dataset.consent]}];
        if (!slot.bdScripts) {
          const template = document.createElement('template');
          // Detached template content remains inert. Only recognized scripts are copied out.
          template.innerHTML = JSON.parse(slot.textContent);
          slot.bdScripts = [...template.content.querySelectorAll('script')].flatMap(node => {
            if (!['', 'module', 'text/javascript', 'application/javascript'].includes((node.getAttribute('type') || '').toLowerCase())) return [];
            const requires = autoCategories(node);
            return requires.length ? [{slot, node, requires}] : [];
          });
        }
        return slot.bdScripts;
      });
  }

  function release({slot, node, requires}) {
    if (activated.has(node) || !requires.every(key => granted[key] === true)) return;
    activated.add(node);
    requires.forEach(key => activeCategories.add(key));
    const script = document.createElement('script');
    for (const name of ['integrity', 'crossorigin', 'referrerpolicy', 'nomodule']) {
      if (node.hasAttribute(name)) script.setAttribute(name, node.getAttribute(name));
    }
    if (node.nonce || node.getAttribute('nonce')) script.nonce = node.nonce || node.getAttribute('nonce');
    if (node.dataset.consentType === 'module' || node.type === 'module') script.type = 'module';
    script.text = node.textContent;
    const src = node.dataset.consentSrc || node.getAttribute('src');
    let finished;
    if (src || script.type === 'module') {
      finished = new Promise(resolve => {
        const timer = setTimeout(resolve, 10000);
        function settle() {
          clearTimeout(timer);
          resolve();
        }
        script.addEventListener('load', settle, {once: true});
        script.addEventListener('error', settle, {once: true});
      });
    }
    if (src) {
      script.async = false;
      script.src = src;
    }
    slot.before(script);
    return finished;
  }

  function releaseGranted() {
    queue = queue.then(async () => {
      for (const slot of slots()) await release(slot);
    }).catch(error => console.error('Could not activate a consent-gated script.', error));
  }

  function recordChoice() {
    if (!config.logUrl) return;
    const endpoint = new URL(config.logUrl, location.href);
    if (endpoint.origin !== location.origin) return;
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const id = [...bytes].map((value, index) =>
      ([4, 6, 8, 10].includes(index) ? '-' : '') + value.toString(16).padStart(2, '0')).join('');
    const body = JSON.stringify({id, site: config.site, version: config.version, granted});
    function send() {
      return fetch(endpoint, {
        method: 'POST',
        credentials: 'omit',
        keepalive: true,
        headers: {'Content-Type': 'application/json', 'X-BrightDesk-Consent': '1'},
        body
      }).then(response => {
        if (response.status >= 500) throw new Error('Consent log is unavailable.');
        if (!response.ok) console.warn('Consent log returned status', response.status);
      });
    }
    send().catch(() => send()).catch(() => console.warn('Could not record the cookie choice.'));
  }

  function save(decision) {
    const checked = Object.fromEntries(inputs.map(input => [input.dataset.bdCategory, input.checked]));
    granted = normalize(decision === 'accept' ? Object.fromEntries(categories.map(key => [key, true])) :
      decision === 'custom' ? checked : {});
    const value = encodeURIComponent(JSON.stringify({version: config.version, granted}));
    document.cookie = config.cookie + '=' + value + '; Path=/; Max-Age=' + (config.days * 86400) +
      '; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
    googleUpdate();
    recordChoice();
    if ([...activeCategories].some(key => !granted[key])) {
      location.reload();
      return;
    }
    if (dialog.open) dialog.close();
    banner.hidden = true;
    if (banner.contains(document.activeElement)) {
      document.querySelector('[data-bd-open]:not(#bd-cookie-ui *)')?.focus();
    }
    releaseGranted();
  }

  document.addEventListener('click', event => {
    if (!(event.target instanceof Element)) return;
    const trigger = event.target.closest('[data-bd-open]');
    if (trigger) {
      event.preventDefault();
      if (!dialog.open) {
        opener = trigger;
        inputs.forEach(input => { input.checked = granted[input.dataset.bdCategory]; });
        dialog.showModal();
        (inputs[0] || dialog.querySelector('button')).focus();
      }
    }
    const decision = event.target.closest('#bd-cookie-ui [data-bd-decision]');
    if (decision) save(decision.dataset.bdDecision);
    if (event.target.closest('#bd-cookie-ui [data-bd-close]')) dialog.close();
  });

  dialog.addEventListener('close', () => {
    if (opener && !opener.closest('[hidden]')) opener.focus();
    else document.querySelector('[data-bd-open]:not(#bd-cookie-ui *)')?.focus();
  });

  dialog.addEventListener('keydown', event => {
    if (event.key !== 'Tab') return;
    const focusable = dialog.querySelectorAll('button:not([disabled]), input:not([disabled])');
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  });

  const existing = readChoice();
  granted = normalize(existing);
  banner.hidden = existing !== null;
  if (existing) googleUpdate();
  releaseGranted();
})();
