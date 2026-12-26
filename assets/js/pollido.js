/*!
 * Pollido WordPress frontend runtime.
 * Evaluates campaigns through the site's WordPress REST proxy and renders
 * campaign HTML inside a sandboxed iframe.
 */
(function () {
  'use strict';

  var config = window.PollidoWP || {};
  var state = {
    campaign: null,
    contextPromise: null,
    contextData: null,
    evaluationPromise: null,
    evaluationResult: null,
    hasEvaluated: false,
    host: null,
    iframe: null,
    showTimer: null,
    impressionSent: false,
    previousFocus: null,
    previousBodyOverflow: null,
    userId: null,
    hasNavigated: false,
    lastPageUrl: null,
    navigationTimer: null,
    autoProductViewed: false,
    autoProductTimer: null
  };

  var USER_STORAGE_KEY = 'pollido_user_id';

  // Campaign HTML is rendered inside a sandboxed iframe with a strict CSP.
  // The allowlist is intentionally conservative: every element and attribute
  // that is not listed here is removed. Scripting elements (script, iframe,
  // object, embed, form), inline event handlers, SVG and external media
  // (video, audio, source) are excluded on purpose, because they are not
  // needed for popup creatives and each of them widens the attack surface.
  var allowedTags = {
    html: true,
    head: true,
    body: true,
    title: true,
    meta: true,
    link: true,
    style: true,
    div: true,
    span: true,
    main: true,
    section: true,
    article: true,
    header: true,
    footer: true,
    nav: true,
    aside: true,
    figure: true,
    figcaption: true,
    address: true,
    h1: true,
    h2: true,
    h3: true,
    h4: true,
    h5: true,
    h6: true,
    p: true,
    a: true,
    button: true,
    img: true,
    br: true,
    hr: true,
    ul: true,
    ol: true,
    li: true,
    dl: true,
    dt: true,
    dd: true,
    blockquote: true,
    cite: true,
    q: true,
    strong: true,
    b: true,
    em: true,
    i: true,
    u: true,
    s: true,
    small: true,
    mark: true,
    sub: true,
    sup: true,
    code: true,
    pre: true,
    kbd: true,
    samp: true,
    var: true,
    table: true,
    thead: true,
    tbody: true,
    tfoot: true,
    tr: true,
    th: true,
    td: true,
    caption: true,
    colgroup: true,
    col: true,
    details: true,
    summary: true,
    label: true,
    time: true
  };

  var allowedAttributes = {
    charset: true,
    name: true,
    content: true,
    class: true,
    id: true,
    title: true,
    alt: true,
    src: true,
    href: true,
    width: true,
    height: true,
    loading: true,
    decoding: true,
    'data-href': true,
    'data-end': true,
    style: true,
    role: true,
    type: true,
    tabindex: true,
    lang: true,
    dir: true,
    rel: true,
    crossorigin: true,
    cite: true,
    datetime: true,
    colspan: true,
    rowspan: true,
    scope: true,
    headers: true,
    start: true,
    reversed: true,
    value: true,
    open: true
  };

  if (!config.restUrl || !config.token || !config.pageToken) {
    return;
  }

  if (window.Pollido && window.Pollido.__pollido) {
    return;
  }

  function readStorage(key) {
    try {
      return window.localStorage.getItem(key);
    } catch (error) {
      return null;
    }
  }

  function writeStorage(key, value) {
    try {
      if (value === null || value === undefined) {
        window.localStorage.removeItem(key);
      } else {
        window.localStorage.setItem(key, value);
      }
    } catch (error) {}
  }

  function sanitizeUserId(value) {
    if (value === null || value === undefined) {
      return '';
    }

    var stringValue = String(value).replace(/[\u0000-\u001f\u007f]/g, '').trim();
    return stringValue.slice(0, 128);
  }

  state.userId = sanitizeUserId(readStorage(USER_STORAGE_KEY)) || null;

  function identifyUser(userId) {
    var value = sanitizeUserId(userId);
    state.userId = value || null;
    state.contextData = null;
    state.contextPromise = null;
    state.evaluationResult = null;
    state.hasEvaluated = false;
    writeStorage(USER_STORAGE_KEY, state.userId);
    return Promise.resolve();
  }

  function resetUser() {
    return identifyUser(null);
  }

  function currentPagePath() {
    return window.location.pathname || '/';
  }

  function currentPageQuery() {
    return String(window.location.search || '').replace(/^\?/, '');
  }

  function debug() {
    if (!config.debug || !window.console || typeof window.console.log !== 'function') {
      return;
    }

    var args = Array.prototype.slice.call(arguments);
    args.unshift('[Pollido]');
    window.console.log.apply(window.console, args);
  }

  function warn() {
    if (!config.debug || !window.console || typeof window.console.warn !== 'function') {
      return;
    }

    var args = Array.prototype.slice.call(arguments);
    args.unshift('[Pollido]');
    window.console.warn.apply(window.console, args);
  }

  function apiRequest(action, payload, keepalive) {
    var url = String(config.restUrl).replace(/\/$/, '') + '/' + action;
    var request = {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'X-Pollido-Token': config.token
      },
      body: JSON.stringify(payload || {})
    };

    if (keepalive) {
      request.keepalive = true;
    }

    return window.fetch(url, request).then(function (response) {
      return response.text().then(function (text) {
        var data = {};
        try {
          data = text ? JSON.parse(text) : {};
        } catch (error) {
          throw new Error('Could not read the Pollido API response.');
        }

        if (!response.ok || data.success === false) {
          var error = new Error(data.message || 'Pollido request failed.');
          error.status = response.status;
          error.code = data.code || '';
          throw error;
        }

        return data;
      });
    });
  }

  function isRetryableError(error) {
    if (!error || !error.status) {
      return true;
    }

    return error.status === 429 || error.status >= 500;
  }

  function apiRequestWithRetry(action, payload, keepalive, retries) {
    return apiRequest(action, payload, keepalive).catch(function (error) {
      if (retries > 0 && isRetryableError(error)) {
        return delay(400).then(function () {
          return apiRequestWithRetry(action, payload, keepalive, retries - 1);
        });
      }

      throw error;
    });
  }

  function requestPageContext() {
    if (state.contextData) {
      return Promise.resolve(state.contextData);
    }

    if (state.contextPromise) {
      return state.contextPromise;
    }

    state.contextPromise = apiRequest('context', {
      pageToken: config.pageToken,
      path: currentPagePath(),
      title: document.title || '',
      userId: state.userId || ''
    }).then(function (data) {
      state.contextPromise = null;
      state.contextData = data;
      return data;
    }, function (error) {
      state.contextPromise = null;
      warn('Could not load page context:', error);
      return null;
    });

    return state.contextPromise;
  }

  function requestNavigationContext() {
    return apiRequest('page', {
      path: currentPagePath(),
      title: document.title || '',
      query: currentPageQuery(),
      userId: state.userId || ''
    }).then(function (data) {
      state.contextData = data;
      return data;
    }, function (error) {
      warn('Could not load page context:', error);
      return null;
    });
  }

  function delay(milliseconds) {
    return new Promise(function (resolve) {
      window.setTimeout(resolve, milliseconds);
    });
  }

  function requestEvaluation(context, retries) {
    return apiRequest('evaluate', {
      context: context
    }).catch(function (error) {
      if (error && error.status === 409 && retries > 0) {
        return delay(300).then(function () {
          return requestEvaluation(context, retries - 1);
        });
      }

      throw error;
    });
  }

  function pickCampaign(data) {
    var campaigns = Array.isArray(data && data.campaigns) ? data.campaigns : [];

    for (var index = 0; index < campaigns.length; index += 1) {
      if (campaigns[index] && campaigns[index].html && campaigns[index].trackingToken) {
        return campaigns[index];
      }
    }

    return null;
  }

  function resetPageState() {
    state.contextPromise = null;
    state.contextData = null;
    state.evaluationPromise = null;
    state.evaluationResult = null;
    state.hasEvaluated = false;
  }

  function evaluatePage(useInitialToken) {
    state.evaluationPromise = null;
    state.contextPromise = null;
    state.contextData = null;
    state.evaluationResult = null;
    state.hasEvaluated = false;

    var contextPromise = useInitialToken ? requestPageContext() : requestNavigationContext();

    state.evaluationPromise = contextPromise.then(function (contextData) {
      if (!contextData) {
        state.evaluationPromise = null;
        return null;
      }

      if (!contextData.context || contextData.eligible === false) {
        state.evaluationPromise = null;
        state.hasEvaluated = true;
        state.evaluationResult = null;
        debug('Pollido evaluation was not performed for this user or page.');
        return null;
      }

      return requestEvaluation(contextData.context, 2).then(function (data) {
        state.evaluationPromise = null;
        state.hasEvaluated = true;
        var campaign = pickCampaign(data);
        state.evaluationResult = campaign;
        if (!campaign) {
          debug('No matching campaign was found for this visitor.');
        }

        return campaign;
      });
    }).catch(function (error) {
      state.evaluationPromise = null;
      warn('Campaign evaluation failed:', error);
      return null;
    });

    return state.evaluationPromise;
  }

  function evaluateCampaign() {
    if (state.hasEvaluated) {
      return Promise.resolve(state.evaluationResult);
    }

    if (state.evaluationPromise) {
      return state.evaluationPromise;
    }

    return evaluatePage(!state.hasNavigated);
  }

  function snoozeKey(campaignId) {
    return 'pollido:snoozeUntil:' + String(campaignId || 'unknown');
  }

  function isSnoozed(campaignId) {
    if (!campaignId) {
      return false;
    }

    try {
      var until = Number(window.localStorage.getItem(snoozeKey(campaignId)) || 0);
      return until > Date.now();
    } catch (error) {
      return false;
    }
  }

  function snoozeCampaign(campaignId) {
    if (!campaignId) {
      return;
    }

    var hours = Number(config.snoozeHours || 0);
    var key = snoozeKey(campaignId);
    try {
      if (hours <= 0) {
        window.localStorage.removeItem(key);
        return;
      }

      window.localStorage.setItem(
        key,
        String(Date.now() + hours * 60 * 60 * 1000)
      );
    } catch (error) {
      debug('Could not save snooze information:', error);
    }
  }

  function scheduleCampaign(campaign, force) {
    if (!campaign || !campaign.html || !campaign.trackingToken) {
      return;
    }

    if (!force && isSnoozed(campaign.id)) {
      debug('Campaign was not shown because its snooze period is active:', campaign.id);
      return;
    }

    if (state.showTimer) {
      window.clearTimeout(state.showTimer);
    }

    var delay = force ? 0 : Math.max(0, Number(config.delayMs || 0));
    state.showTimer = window.setTimeout(function () {
      state.showTimer = null;
      renderCampaign(campaign);
    }, delay);
  }

  function isSafeNavigationUrl(value) {
    if (!value || typeof value !== 'string') {
      return false;
    }

    try {
      var parsed = new URL(value, window.location.href);
      return parsed.protocol === 'http:' ||
        parsed.protocol === 'https:' ||
        parsed.protocol === 'mailto:' ||
        parsed.protocol === 'tel:';
    } catch (error) {
      return false;
    }
  }

  function isSafeDataImage(value) {
    if (!value || typeof value !== 'string') {
      return false;
    }

    var normalized = value.replace(/[\u0000-\u0020]+/g, '').toLowerCase();
    return /^data:image\/(png|jpe?g|gif|webp|avif);base64,/i.test(normalized);
  }

  function isSafeElementUrl(value, allowDataImage) {
    if (!value || typeof value !== 'string') {
      return false;
    }

    var normalized = value.replace(/[\u0000-\u0020]+/g, '').toLowerCase();
    if (normalized.indexOf('data:') === 0) {
      return !!allowDataImage && isSafeDataImage(value);
    }

    try {
      var parsed = new URL(value, window.location.href);
      return parsed.protocol === 'http:' ||
        parsed.protocol === 'https:' ||
        parsed.protocol === 'mailto:' ||
        parsed.protocol === 'tel:';
    } catch (error) {
      return false;
    }
  }

  function isSafeCssUrl(value) {
    if (isSafeDataImage(value)) {
      return true;
    }

    try {
      var parsed = new URL(value, window.location.href);
      return parsed.protocol === 'http:' || parsed.protocol === 'https:';
    } catch (error) {
      return false;
    }
  }

  function isAllowedStylesheetLink(element) {
    var rel = String(element.getAttribute('rel') || '').toLowerCase();
    var href = String(element.getAttribute('href') || '');
    if (rel.indexOf('stylesheet') === -1 || !href) {
      return false;
    }

    try {
      var parsed = new URL(href, window.location.href);
      return parsed.protocol === 'https:' && parsed.hostname === 'fonts.googleapis.com';
    } catch (error) {
      return false;
    }
  }

  function sanitizeCss(value) {
    var css = String(value || '');
    css = css.replace(/@import[^;]*(?:;|$)/gi, '');
    css = css.replace(/expression\s*\([^)]*\)/gi, '');
    css = css.replace(/url\(\s*(["']?)(.*?)\1\s*\)/gi, function (match, quote, url) {
      return isSafeCssUrl(url) ? match : 'none';
    });
    return css;
  }

  function isAllowedAttribute(name) {
    return !!allowedAttributes[name] ||
      name.indexOf('aria-') === 0 ||
      name.indexOf('data-pollido-') === 0 ||
      name.indexOf('data-mh-') === 0;
  }

  function sanitizeCampaignDocument(rawHtml, campaign) {
    var parsed = new DOMParser().parseFromString(String(rawHtml || ''), 'text/html');
    var elements = parsed.querySelectorAll('*');

    for (var elementIndex = 0; elementIndex < elements.length; elementIndex += 1) {
      var element = elements[elementIndex];
      var tagName = element.tagName.toLowerCase();

      if (!allowedTags[tagName]) {
        if (element.parentNode) {
          element.parentNode.removeChild(element);
        }
        continue;
      }

      if (tagName === 'link' && !isAllowedStylesheetLink(element)) {
        if (element.parentNode) {
          element.parentNode.removeChild(element);
        }
        continue;
      }

      var attributes = Array.prototype.slice.call(element.attributes || []);
      for (var attributeIndex = 0; attributeIndex < attributes.length; attributeIndex += 1) {
        var attribute = attributes[attributeIndex];
        var name = attribute.name.toLowerCase();
        var value = attribute.value || '';

        if (!isAllowedAttribute(name)) {
          element.removeAttribute(attribute.name);
          continue;
        }

        if (name === 'style') {
          element.setAttribute(attribute.name, sanitizeCss(value));
          continue;
        }

        if (name === 'href' || name === 'src') {
          var allowDataImage = name === 'src' && tagName === 'img';
          if (!isSafeElementUrl(value, allowDataImage)) {
            element.removeAttribute(attribute.name);
          }
          continue;
        }

        if (name === 'data-mh-url' && !isSafeElementUrl(value, false)) {
          element.removeAttribute(attribute.name);
        }
      }

      if (tagName === 'style') {
        element.textContent = sanitizeCss(element.textContent);
      }
    }

    var output = document.implementation.createHTMLDocument(campaign.name || 'Pollido');
    if (parsed.documentElement.getAttribute('lang')) {
      output.documentElement.setAttribute('lang', parsed.documentElement.getAttribute('lang'));
    }

    var metadata = parsed.querySelectorAll('meta[charset], meta[name="viewport"], meta[name="color-scheme"]');
    for (var metadataIndex = 0; metadataIndex < metadata.length; metadataIndex += 1) {
      output.head.appendChild(metadata[metadataIndex].cloneNode(true));
    }

    var links = parsed.querySelectorAll('head link');
    for (var linkIndex = 0; linkIndex < links.length; linkIndex += 1) {
      output.head.appendChild(links[linkIndex].cloneNode(true));
    }

    var styles = parsed.querySelectorAll('style');
    for (var styleIndex = 0; styleIndex < styles.length; styleIndex += 1) {
      output.head.appendChild(styles[styleIndex].cloneNode(true));
    }

    var bodyAttributes = ['class', 'lang', 'dir'];
    for (var bodyAttributeIndex = 0; bodyAttributeIndex < bodyAttributes.length; bodyAttributeIndex += 1) {
      var bodyAttribute = bodyAttributes[bodyAttributeIndex];
      if (parsed.body.hasAttribute(bodyAttribute)) {
        output.body.setAttribute(bodyAttribute, parsed.body.getAttribute(bodyAttribute));
      }
    }

    while (parsed.body.firstChild) {
      var sourceChild = parsed.body.firstChild;
      parsed.body.removeChild(sourceChild);
      output.body.appendChild(sourceChild);
    }

    var campaignDialog = output.querySelector('[role="dialog"]');
    if (campaignDialog && !campaignDialog.hasAttribute('tabindex')) {
      campaignDialog.setAttribute('tabindex', '-1');
    }

    output.body.setAttribute('data-pollido-campaign-id', String(campaign.id || ''));
    output.body.setAttribute('data-pollido-open-new-tab', config.openInNewTab ? '1' : '0');
    try {
      var currentUrl = new URL(window.location.href);
      output.body.setAttribute('data-pollido-base-url', currentUrl.origin + currentUrl.pathname);
    } catch (error) {
      output.body.setAttribute('data-pollido-base-url', window.location.origin + window.location.pathname);
    }

    var frameScriptSource = "'none'";
    try {
      var parsedFrameUrl = new URL(String(config.frameScriptUrl || ''), window.location.href);
      if (parsedFrameUrl.protocol === 'http:' || parsedFrameUrl.protocol === 'https:') {
        frameScriptSource = parsedFrameUrl.origin + parsedFrameUrl.pathname;
      }
    } catch (error) {}

    var csp = [
      "default-src 'none'",
      'script-src ' + frameScriptSource,
      "style-src 'unsafe-inline' https://fonts.googleapis.com",
      'img-src https: http: data:',
      'font-src https://fonts.gstatic.com https: data:',
      "connect-src 'none'",
      "form-action 'none'",
      "base-uri 'none'",
      "object-src 'none'",
      "frame-src 'none'",
      "worker-src 'none'",
      "manifest-src 'none'"
    ].join('; ');

    var cspMeta = output.createElement('meta');
    cspMeta.setAttribute('http-equiv', 'Content-Security-Policy');
    cspMeta.setAttribute('content', csp);
    output.head.insertBefore(cspMeta, output.head.firstChild);

    var frameScript = output.createElement('script');
    frameScript.src = String(config.frameScriptUrl || '');
    frameScript.async = false;
    output.body.appendChild(frameScript);

    return '<!DOCTYPE html>\n' + output.documentElement.outerHTML;
  }

  function trackImpression() {
    if (
      state.impressionSent ||
      !state.campaign ||
      !state.campaign.trackingToken
    ) {
      return;
    }

    state.impressionSent = true;
    apiRequestWithRetry('impression', {
      trackingToken: state.campaign.trackingToken
    }, true, 2).catch(function (error) {
      warn('Could not record impression:', error);
    });
  }

  function trackInteraction(eventName) {
    if (!state.campaign || !state.campaign.trackingToken) {
      return;
    }

    apiRequestWithRetry('track', {
      trackingToken: state.campaign.trackingToken,
      event: eventName
    }, true, 2).catch(function (error) {
      warn('Could not record interaction:', error);
    });
  }

  function removePopup() {
    debug('Removing popup', state.campaign && state.campaign.id);
    if (state.host && state.host.parentNode) {
      state.host.parentNode.removeChild(state.host);
    }

    if (state.previousBodyOverflow !== null && document.body) {
      document.body.style.overflow = state.previousBodyOverflow;
    }

    if (state.previousFocus && typeof state.previousFocus.focus === 'function') {
      try {
        state.previousFocus.focus();
      } catch (error) {}
    }

    state.previousBodyOverflow = null;
    state.previousFocus = null;
    state.host = null;
    state.iframe = null;
    state.campaign = null;
    state.impressionSent = false;
  }

  function renderCampaign(campaign) {
    if (!campaign || !campaign.html || !campaign.trackingToken || !document.body) {
      return;
    }

    if (state.host) {
      removePopup();
    }

    var sandboxDocument;
    try {
      sandboxDocument = sanitizeCampaignDocument(campaign.html, campaign);
    } catch (error) {
      warn('Could not prepare campaign HTML:', error);
      return;
    }

    state.campaign = campaign;
    state.impressionSent = false;
    state.previousFocus = document.activeElement;
    state.previousBodyOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';

    var host = document.createElement('div');
    host.id = 'pollido-campaign-host';
    host.setAttribute('role', 'dialog');
    host.setAttribute('aria-modal', 'true');
    host.setAttribute('aria-label', campaign.name || 'Pollido campaign');
    host.style.position = 'fixed';
    host.style.inset = '0';
    host.style.zIndex = '2147483647';
    host.style.width = '100%';
    host.style.height = '100%';
    host.style.pointerEvents = 'auto';

    var iframe = document.createElement('iframe');
    iframe.title = campaign.name || 'Pollido campaign';
    iframe.setAttribute('sandbox', 'allow-scripts allow-popups allow-popups-to-escape-sandbox');
    iframe.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
    iframe.setAttribute('allow', "camera 'none'; microphone 'none'; geolocation 'none'; payment 'none'; usb 'none'");
    iframe.style.display = 'block';
    iframe.style.width = '100%';
    iframe.style.height = '100%';
    iframe.style.border = '0';
    iframe.style.background = 'transparent';

    if ('srcdoc' in iframe) {
      iframe.srcdoc = sandboxDocument;
    } else {
      iframe.setAttribute('srcdoc', sandboxDocument);
    }

    iframe.addEventListener('load', function handleLoad() {
      iframe.removeEventListener('load', handleLoad);
      trackImpression();
      try {
        iframe.focus();
      } catch (error) {
        debug('Could not focus the campaign iframe:', error);
      }
    });

    state.host = host;
    state.iframe = iframe;
    host.appendChild(iframe);
    document.body.appendChild(host);
    debug('Showing campaign:', campaign.id);
  }

  function handleFrameMessage(event) {
    if (!state.iframe || event.source !== state.iframe.contentWindow) {
      return;
    }

    var message = event.data || {};
    if (
      !state.campaign ||
      String(message.campaignId || '') !== String(state.campaign.id || '')
    ) {
      return;
    }

    debug('Frame message:', message.type);
    if (message.type === 'pollido:click') {
      var clickedCampaignId = state.campaign && state.campaign.id;
      trackInteraction('click');
      var clickHref = message.href || '';
      removePopup();
      snoozeCampaign(clickedCampaignId);

      if (!config.openInNewTab && isSafeNavigationUrl(clickHref)) {
        window.location.href = clickHref;
        return;
      }

      if (config.openInNewTab && !message.opened && isSafeNavigationUrl(clickHref)) {
        var opened = window.open(clickHref, '_blank');
        if (opened) {
          opened.opener = null;
        } else {
          window.location.href = clickHref;
        }
      }
      return;
    }

    if (message.type === 'pollido:close') {
      var closedCampaignId = state.campaign && state.campaign.id;
      trackInteraction('close');
      var closeHref = message.href || '';
      removePopup();
      snoozeCampaign(closedCampaignId);

      if (closeHref && closeHref !== '#' && isSafeNavigationUrl(closeHref)) {
        window.location.href = closeHref;
      }
    }
  }

  function isValidEventName(name) {
    if (typeof name !== 'string') {
      return false;
    }

    var value = name.trim();
    if (!value || value.length > 64 || /[\u0000-\u001f\u007f]/.test(value)) {
      return false;
    }

    return value.charAt(0) !== '$' || value === '$purchase';
  }

  function sanitizeEventProperties(properties) {
    if (properties === undefined || properties === null) {
      return {};
    }

    if (typeof properties !== 'object' || Array.isArray(properties)) {
      return null;
    }

    var keys = Object.keys(properties);
    if (keys.length > 30) {
      return null;
    }

    var clean = {};
    for (var index = 0; index < keys.length; index += 1) {
      var key = keys[index];
      if (!/^[A-Za-z0-9_-]{1,40}$/.test(key)) {
        return null;
      }

      var value = properties[key];
      if (value === null || typeof value === 'boolean') {
        clean[key] = value;
      } else if (typeof value === 'number') {
        if (!isFinite(value)) {
          return null;
        }
        clean[key] = value;
      } else if (typeof value === 'string') {
        var text = value.replace(/[\u0000-\u001f\u007f]/g, '');
        var maxLength = key === 'url' || key === 'path' || key === 'referrer' ? 2048 : 500;
        clean[key] = text.slice(0, maxLength);
      } else {
        return null;
      }
    }

    return clean;
  }

  function generateEventId() {
    try {
      if (window.crypto && typeof window.crypto.randomUUID === 'function') {
        return window.crypto.randomUUID();
      }
    } catch (error) {}

    return 'evt-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
  }

  function trackEvent(name, properties, options) {
    options = options || {};
    var eventName = typeof name === 'string' ? name.trim() : '';
    if (!isValidEventName(eventName)) {
      warn('Invalid Pollido event name:', name);
      return Promise.resolve(null);
    }

    var cleanProperties = sanitizeEventProperties(properties);
    if (cleanProperties === null) {
      warn('Invalid Pollido event fields:', name);
      return Promise.resolve(null);
    }

    if (eventName === 'Product Viewed') {
      state.autoProductViewed = true;
    }

    var payload = {
      name: eventName,
      properties: cleanProperties,
      eventId: generateEventId(),
      userId: state.userId || ''
    };

    return apiRequestWithRetry('event', payload, options.keepalive !== false, 2).catch(function (error) {
      warn('Event could not be sent:', error);
      return null;
    });
  }

  function purchaseEvent(properties) {
    var props = properties && typeof properties === 'object' && !Array.isArray(properties) ? properties : {};
    if (props.orderId === undefined || props.orderId === null || String(props.orderId).trim() === '') {
      consoleWarn('orderId is required for the purchase call.');
      return Promise.resolve(null);
    }

    return trackEvent('$purchase', props, { keepalive: true });
  }

  function manualPage() {
    var url = window.location.href;
    if (state.hasEvaluated && url === state.lastPageUrl) {
      return Promise.resolve(state.evaluationResult);
    }

    state.lastPageUrl = url;
    state.hasNavigated = true;
    resetAutoProductState();

    return evaluatePage(false).then(function (campaign) {
      if (campaign && config.autoEvaluate) {
        scheduleCampaign(campaign, false);
      }
      scheduleAutoProductFallback();
      return campaign;
    });
  }

  function handlePageNavigation() {
    if (state.navigationTimer) {
      window.clearTimeout(state.navigationTimer);
    }

    state.navigationTimer = window.setTimeout(function () {
      state.navigationTimer = null;
      performPageNavigation();
    }, 50);
  }

  function performPageNavigation() {
    var url = window.location.href;
    if (url === state.lastPageUrl) {
      return;
    }

    state.lastPageUrl = url;
    state.hasNavigated = true;
    resetPageState();
    resetAutoProductState();

    if (config.trackPageViews) {
      evaluatePage(false).then(function (campaign) {
        if (campaign && config.autoEvaluate) {
          scheduleCampaign(campaign, false);
        }
        scheduleAutoProductFallback();
      });
    } else if (config.autoTrack) {
      scheduleAutoProductFallback();
    }
  }

  function installSpaWatchers() {
    ['pushState', 'replaceState'].forEach(function (method) {
      var original = window.history[method];
      if (typeof original !== 'function' || original.__pollidoWrapped) {
        return;
      }

      var wrapped = function () {
        var result = original.apply(this, arguments);
        handlePageNavigation();
        return result;
      };
      wrapped.__pollidoWrapped = true;

      try {
        window.history[method] = wrapped;
      } catch (error) {}
    });

    window.addEventListener('popstate', handlePageNavigation);
    window.addEventListener('hashchange', handlePageNavigation);
  }

  // --- Optional automatic tracking (GA4 / Meta Pixel / JSON-LD Product) ---

  var autoTrackState = {
    pending: {}
  };

  function consoleWarn() {
    if (!window.console || typeof window.console.warn !== 'function') {
      return;
    }

    var args = Array.prototype.slice.call(arguments);
    args.unshift('[Pollido]');
    window.console.warn.apply(window.console, args);
  }

  function autoText(value) {
    if (value === null || value === undefined || typeof value === 'boolean') {
      return null;
    }

    if (typeof value === 'number') {
      return isFinite(value) ? String(value) : null;
    }

    if (typeof value !== 'string') {
      return null;
    }

    var text = value.trim();
    if (!text) {
      return null;
    }

    var lower = text.toLowerCase();
    if (lower === 'undefined' || lower === 'null' || /^\{\{.*\}\}$/.test(text)) {
      return null;
    }

    return text;
  }

  function autoNumber(value) {
    if (typeof value === 'number') {
      return isFinite(value) ? value : null;
    }

    if (typeof value === 'string') {
      var text = value.trim();
      if (!text || /^\{\{.*\}\}$/.test(text)) {
        return null;
      }
      var number = Number(text.replace(',', '.'));
      return isFinite(number) ? number : null;
    }

    return null;
  }

  function compactProperties(source) {
    var out = {};
    var keys = Object.keys(source || {});
    for (var index = 0; index < keys.length; index += 1) {
      var key = keys[index];
      if (source[key] !== null && source[key] !== undefined && source[key] !== '') {
        out[key] = source[key];
      }
    }
    return out;
  }

  function gaCategory(item) {
    item = item || {};
    var keys = ['item_category', 'item_category2', 'item_category3', 'item_category4', 'item_category5'];
    var values = [];
    for (var index = 0; index < keys.length; index += 1) {
      var value = autoText(item[keys[index]]);
      if (value) {
        values.push(value);
      }
    }

    return {
      category: values.length ? values[values.length - 1] : null,
      categoryPath: values.length > 1 ? values.join(' > ') : null
    };
  }

  function gaProduct(item) {
    item = item || {};
    var productId = autoText(item.item_id !== undefined ? item.item_id : item.id);
    var productName = autoText(item.item_name !== undefined ? item.item_name : item.name);
    if (!productId && !productName) {
      return null;
    }

    var category = gaCategory(item);
    return compactProperties({
      productId: productId,
      productName: productName,
      brand: autoText(item.item_brand !== undefined ? item.item_brand : item.brand),
      category: category.category,
      categoryPath: category.categoryPath,
      price: autoNumber(item.price),
      quantity: autoNumber(item.quantity)
    });
  }

  function metaProduct(params) {
    params = params || {};
    var contents = Array.isArray(params.contents) && params.contents.length ? params.contents[0] : {};
    contents = contents && typeof contents === 'object' ? contents : {};
    var contentIds = Array.isArray(params.content_ids) ? params.content_ids : [];
    var productId = autoText(contentIds.length ? contentIds[0] : (params.content_id !== undefined ? params.content_id : contents.id));
    var productName = autoText(
      params.content_name !== undefined
        ? params.content_name
        : (contents.title !== undefined ? contents.title : contents.name)
    );
    if (!productId && !productName) {
      return null;
    }

    return compactProperties({
      productId: productId,
      productName: productName,
      brand: autoText(params.content_brand !== undefined ? params.content_brand : contents.brand),
      category: autoText(params.content_category !== undefined ? params.content_category : contents.category),
      price: autoNumber(params.value !== undefined ? params.value : contents.price),
      quantity: autoNumber(contents.quantity !== undefined ? contents.quantity : params.num_items)
    });
  }

  function mapGa4Event(name, params) {
    params = params && typeof params === 'object' ? params : {};
    var items = Array.isArray(params.items) ? params.items : [];
    var first = items.length && items[0] && typeof items[0] === 'object' ? items[0] : {};
    var props = null;
    var category = null;
    var orderId = null;
    var ids = [];
    var index = 0;

    switch (String(name || '').toLowerCase()) {
      case 'view_item':
        props = gaProduct(first);
        return props ? { name: 'Product Viewed', properties: props } : null;

      case 'view_item_list':
        category = autoText(params.item_list_name) || gaCategory(first).category || autoText(params.item_list_id);
        return category ? { name: 'Category Viewed', properties: { category: category } } : null;

      case 'search':
        var query = autoText(params.search_term);
        if (!query) {
          return null;
        }
        return {
          name: 'Search',
          properties: compactProperties({
            query: query,
            resultCount: autoNumber(params.resultCount !== undefined ? params.resultCount : params.results)
          })
        };

      case 'add_to_cart':
        props = gaProduct(first);
        return props ? { name: 'Add To Cart', properties: props } : null;

      case 'remove_from_cart':
        props = gaProduct(first);
        return props ? { name: 'Remove From Cart', properties: props } : null;

      case 'begin_checkout':
        if (!items.length) {
          return null;
        }
        for (index = 0; index < items.length; index += 1) {
          var checkoutId = autoText(items[index] && items[index].item_id);
          if (checkoutId) {
            ids.push(checkoutId);
          }
        }
        return {
          name: 'Begin Checkout',
          properties: compactProperties({
            itemCount: items.length,
            productIds: ids.length ? ids.join(',') : null
          })
        };

      case 'purchase':
        orderId = autoText(params.transaction_id);
        if (!orderId) {
          consoleWarn('GA4 purchase event has no transaction_id; not sent to Pollido.');
          return null;
        }
        category = gaCategory(first);
        return {
          name: '$purchase',
          properties: compactProperties({
            orderId: orderId,
            itemCount: items.length ? items.length : autoNumber(params.num_items),
            brand: autoText(first.item_brand !== undefined ? first.item_brand : first.brand),
            category: category.category
          })
        };

      case 'add_to_wishlist':
        props = gaProduct(first);
        return props ? { name: 'Add To Wishlist', properties: props } : null;

      case 'sign_up':
        return { name: 'Sign Up', properties: { method: autoText(params.method) || 'website' } };

      case 'login':
        return { name: 'Login', properties: { method: autoText(params.method) || 'website' } };

      default:
        return null;
    }
  }

  function mapMetaEvent(name, params, options) {
    params = params && typeof params === 'object' ? params : {};
    options = options && typeof options === 'object' ? options : {};
    var contents = Array.isArray(params.contents) ? params.contents : [];
    var firstContent = contents.length && contents[0] && typeof contents[0] === 'object' ? contents[0] : {};
    var props = null;
    var orderId = null;
    var ids = [];
    var index = 0;
    var normalized = String(name || '').toLowerCase();

    if (normalized === 'viewcontent') {
      props = metaProduct(params);
      return props ? { name: 'Product Viewed', properties: props } : null;
    }

    if (normalized === 'addtocart') {
      props = metaProduct(params);
      return props ? { name: 'Add To Cart', properties: props } : null;
    }

    if (normalized === 'initiatecheckout') {
      var contentIds = Array.isArray(params.content_ids) ? params.content_ids : [];
      for (index = 0; index < contentIds.length; index += 1) {
        var contentId = autoText(contentIds[index]);
        if (contentId) {
          ids.push(contentId);
        }
      }
      var itemCount = contents.length || autoNumber(params.num_items) || contentIds.length;
      if (!itemCount && !ids.length) {
        return null;
      }
      return {
        name: 'Begin Checkout',
        properties: compactProperties({
          itemCount: itemCount || null,
          productIds: ids.length ? ids.join(',') : null
        })
      };
    }

    if (normalized === 'purchase') {
      orderId = autoText(params.order_id !== undefined ? params.order_id : options.eventID);
      if (!orderId) {
        consoleWarn('Meta Pixel Purchase event has no order_id/eventID; not sent to Pollido.');
        return null;
      }
      return {
        name: '$purchase',
        properties: compactProperties({
          orderId: orderId,
          itemCount: contents.length || autoNumber(params.num_items),
          brand: autoText(params.content_brand !== undefined ? params.content_brand : firstContent.brand),
          category: autoText(params.content_category !== undefined ? params.content_category : firstContent.category)
        })
      };
    }

    if (normalized === 'addtowishlist') {
      props = metaProduct(params);
      return props ? { name: 'Add To Wishlist', properties: props } : null;
    }

    if (normalized === 'search') {
      var metaQuery = autoText(params.search_string !== undefined ? params.search_string : params.query);
      return metaQuery ? { name: 'Search', properties: { query: metaQuery } } : null;
    }

    if (normalized === 'completeregistration') {
      return { name: 'Sign Up', properties: { method: autoText(params.method) || 'meta' } };
    }

    return null;
  }

  function queueAutoEvent(mapped) {
    if (!mapped || !mapped.name) {
      return;
    }

    var name = mapped.name;
    var props = mapped.properties && typeof mapped.properties === 'object' ? mapped.properties : {};
    var key = name + '|' + String(props.productId || props.orderId || props.query || props.category || '');
    var pending = autoTrackState.pending[key];
    var propKey = '';

    if (name === 'Product Viewed') {
      state.autoProductViewed = true;
    }

    if (pending) {
      for (propKey in props) {
        if (
          Object.prototype.hasOwnProperty.call(props, propKey) &&
          (pending.properties[propKey] === undefined || pending.properties[propKey] === null || pending.properties[propKey] === '')
        ) {
          pending.properties[propKey] = props[propKey];
        }
      }
      window.clearTimeout(pending.timer);
    } else {
      var copy = {};
      for (propKey in props) {
        if (Object.prototype.hasOwnProperty.call(props, propKey)) {
          copy[propKey] = props[propKey];
        }
      }
      pending = { properties: copy, timer: null };
      autoTrackState.pending[key] = pending;
    }

    pending.timer = window.setTimeout(function () {
      delete autoTrackState.pending[key];
      if (name === '$purchase') {
        if (!pending.properties.orderId) {
          consoleWarn('Purchase cannot be sent without orderId.');
          return;
        }
        trackEvent('$purchase', pending.properties, { keepalive: true });
      } else {
        trackEvent(name, pending.properties, { keepalive: false });
      }
    }, 450);
  }

  function processGaEntry(entry) {
    if (!entry || typeof entry !== 'object') {
      return;
    }

    if (typeof entry.length === 'number' && typeof entry[0] === 'string') {
      if (entry[0] === 'event' && typeof entry[1] === 'string') {
        var commandMapped = mapGa4Event(entry[1], entry[2] || {});
        if (commandMapped) {
          queueAutoEvent(commandMapped);
        }
      }
      return;
    }

    if (typeof entry.event === 'string') {
      var params = entry.ecommerce && typeof entry.ecommerce === 'object'
        ? Object.assign({}, entry, entry.ecommerce)
        : entry;
      var mapped = mapGa4Event(entry.event, params);
      if (mapped) {
        queueAutoEvent(mapped);
      }
    }
  }

  function installGaAutoTrack() {
    var dataLayer = Array.isArray(window.dataLayer) ? window.dataLayer : (window.dataLayer = []);
    if (dataLayer.__pollidoWrapped) {
      return;
    }

    for (var index = 0; index < dataLayer.length; index += 1) {
      processGaEntry(dataLayer[index]);
    }

    var originalPush = dataLayer.push;
    dataLayer.push = function () {
      for (var argumentIndex = 0; argumentIndex < arguments.length; argumentIndex += 1) {
        processGaEntry(arguments[argumentIndex]);
      }
      if (typeof originalPush === 'function') {
        return originalPush.apply(this, arguments);
      }
      return Array.prototype.push.apply(this, arguments);
    };
    dataLayer.__pollidoWrapped = true;
  }

  function wrapFbq(fn) {
    if (typeof fn !== 'function' || fn.__pollidoWrapped) {
      return fn;
    }

    var wrapped = function () {
      var args = arguments;
      if (
        typeof args[0] === 'string' &&
        (args[0] === 'track' || args[0] === 'trackCustom') &&
        typeof args[1] === 'string'
      ) {
        if (args[0] === 'track') {
          var mapped = mapMetaEvent(args[1], args[2] || {}, args[3] || {});
          if (mapped) {
            queueAutoEvent(mapped);
          }
        }
      }
      return fn.apply(this, args);
    };
    wrapped.__pollidoWrapped = true;

    try {
      for (var key in fn) {
        if (Object.prototype.hasOwnProperty.call(fn, key)) {
          wrapped[key] = fn[key];
        }
      }
    } catch (error) {}

    if (fn.callMethod) {
      wrapped.callMethod = fn.callMethod;
    }
    if (fn.queue) {
      wrapped.queue = fn.queue;
    }
    if (fn.loaded !== undefined) {
      wrapped.loaded = fn.loaded;
    }
    if (fn.version) {
      wrapped.version = fn.version;
    }

    return wrapped;
  }

  function installMetaAutoTrack() {
    var stored = typeof window.fbq === 'function' ? wrapFbq(window.fbq) : window.fbq;
    try {
      Object.defineProperty(window, 'fbq', {
        configurable: true,
        enumerable: true,
        get: function () {
          return stored;
        },
        set: function (value) {
          stored = wrapFbq(value);
        }
      });
      if (typeof stored === 'function') {
        stored = wrapFbq(stored);
      }
    } catch (error) {
      if (typeof window.fbq === 'function') {
        window.fbq = wrapFbq(window.fbq);
      }
    }
  }

  function findJsonLdProduct(node) {
    if (!node || typeof node !== 'object') {
      return null;
    }

    if (Array.isArray(node)) {
      for (var index = 0; index < node.length; index += 1) {
        var arrayResult = findJsonLdProduct(node[index]);
        if (arrayResult) {
          return arrayResult;
        }
      }
      return null;
    }

    var types = node['@type'];
    var isProduct = typeof types === 'string'
      ? types.toLowerCase() === 'product'
      : Array.isArray(types) && types.some(function (type) { return String(type).toLowerCase() === 'product'; });
    if (isProduct) {
      return node;
    }

    if (node['@graph']) {
      return findJsonLdProduct(node['@graph']);
    }

    return null;
  }

  function metaContent(name) {
    var element = document.querySelector('meta[property="' + name + '"], meta[name="' + name + '"]');
    return element ? element.getAttribute('content') : null;
  }

  function extractProductData() {
    var scripts = document.querySelectorAll('script[type="application/ld+json"]');
    for (var index = 0; index < scripts.length; index += 1) {
      var parsed = null;
      try {
        parsed = JSON.parse(scripts[index].textContent || '');
      } catch (error) {
        continue;
      }

      var product = findJsonLdProduct(parsed);
      if (!product) {
        continue;
      }

      var brand = product.brand;
      if (brand && typeof brand === 'object') {
        brand = brand.name;
      }

      var offers = product.offers;
      if (Array.isArray(offers)) {
        offers = offers[0];
      }
      var price = offers && typeof offers === 'object'
        ? (offers.price !== undefined ? offers.price : offers.lowPrice)
        : product.price;
      var category = Array.isArray(product.category) ? product.category.join(', ') : product.category;
      var jsonLdProperties = compactProperties({
        productId: autoText(
          product.sku !== undefined
            ? product.sku
            : (product.productID !== undefined ? product.productID : product.mpn)
        ),
        productName: autoText(product.name),
        brand: autoText(brand),
        category: autoText(category),
        price: autoNumber(price)
      });
      if (Object.keys(jsonLdProperties).length) {
        return jsonLdProperties;
      }
    }

    var metaProperties = compactProperties({
      productId: autoText(metaContent('product:retailer_item_id') || metaContent('product:sku') || metaContent('product:product_id')),
      productName: autoText(metaContent('og:title') || metaContent('product:title')),
      brand: autoText(metaContent('product:brand')),
      category: autoText(metaContent('product:category')),
      price: autoNumber(metaContent('product:price:amount'))
    });

    return Object.keys(metaProperties).length ? metaProperties : null;
  }

  function resetAutoProductState() {
    state.autoProductViewed = false;
    if (state.autoProductTimer) {
      window.clearTimeout(state.autoProductTimer);
      state.autoProductTimer = null;
    }
  }

  function scheduleAutoProductFallback() {
    if (!config.autoTrack) {
      return;
    }

    if (state.autoProductTimer) {
      window.clearTimeout(state.autoProductTimer);
    }

    state.autoProductTimer = window.setTimeout(function () {
      state.autoProductTimer = null;
      if (state.autoProductViewed) {
        return;
      }

      var key = '';
      for (key in autoTrackState.pending) {
        if (key.indexOf('Product Viewed|') === 0) {
          return;
        }
      }

      var product = extractProductData();
      if (!product) {
        return;
      }

      state.autoProductViewed = true;
      trackEvent('Product Viewed', product, { keepalive: false });
    }, 1200);
  }

  function installAutoTrack() {
    installGaAutoTrack();
    installMetaAutoTrack();
  }

  function closestByAttribute(element, attribute) {
    while (element && element.nodeType === 1) {
      if (element.hasAttribute(attribute)) {
        return element;
      }
      element = element.parentElement;
    }
    return null;
  }

  function handleTriggerClick(event) {
    var trigger = closestByAttribute(event.target, 'data-pollido-trigger');
    if (!trigger) {
      return;
    }

    event.preventDefault();
    evaluateCampaign().then(function (campaign) {
      scheduleCampaign(campaign, true);
    });
  }

  function closeCampaign() {
    if (state.campaign) {
      trackInteraction('close');
    }
    removePopup();
    return Promise.resolve();
  }

  function publicInit(options) {
    if (options && typeof options === 'object') {
      if (options.autoEvaluate !== undefined) {
        config.autoEvaluate = !!options.autoEvaluate;
      }
      if (options.trackPageViews !== undefined) {
        config.trackPageViews = !!options.trackPageViews;
      }
      if (options.autoTrack !== undefined) {
        if (!!options.autoTrack && !config.autoTrack) {
          config.autoTrack = true;
          installAutoTrack();
        } else if (!options.autoTrack) {
          config.autoTrack = false;
        }
      }
      if (options.debug !== undefined) {
        config.debug = !!options.debug;
      }
    }
    return Promise.resolve();
  }

  function exposePublicApi() {
    var api = {
      __pollido: true,
      version: '1.0.0',
      init: publicInit,
      identify: identifyUser,
      reset: resetUser,
      track: trackEvent,
      page: manualPage,
      purchase: purchaseEvent,
      close: closeCampaign
    };

    var queue = (window.Pollido && Array.isArray(window.Pollido._q)) ? window.Pollido._q : [];
    window.Pollido = api;

    for (var index = 0; index < queue.length; index += 1) {
      var entry = queue[index];
      if (!Array.isArray(entry) || !entry[0] || typeof api[entry[0]] !== 'function') {
        continue;
      }
      try {
        api[entry[0]].apply(api, Array.isArray(entry[1]) ? entry[1] : []);
      } catch (error) {}
    }
  }

  function init() {
    state.lastPageUrl = window.location.href;

    // Reconcile the stored identity with the server-rendered config: signing
    // in identifies the visitor (wp_<id>), signing out clears the identity so
    // the next session stays anonymous. Runs before the queued-call replay so
    // an explicit identify() from the page still wins.
    if (config.userId) {
      identifyUser(config.userId);
    } else if (state.userId) {
      resetUser();
    }

    window.addEventListener('message', handleFrameMessage);
    document.addEventListener('click', handleTriggerClick, true);
    window.addEventListener('pollido:open', function () {
      evaluateCampaign().then(function (campaign) {
        scheduleCampaign(campaign, true);
      });
    });

    exposePublicApi();
    installSpaWatchers();

    if (config.autoTrack) {
      installAutoTrack();
      scheduleAutoProductFallback();
    }

    if (config.autoEvaluate) {
      evaluateCampaign().then(function (campaign) {
        scheduleCampaign(campaign, false);
      });
    }

    window.dispatchEvent(new CustomEvent('pollido:ready'));
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
