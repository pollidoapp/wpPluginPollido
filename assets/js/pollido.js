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
    previousBodyOverflow: null
  };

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
          throw new Error('Pollido API yanıtı okunamadı.');
        }

        if (!response.ok || data.success === false) {
          var error = new Error(data.message || 'Pollido isteği başarısız oldu.');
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
      path: window.location.pathname || '/',
      title: document.title || ''
    }).then(function (data) {
      state.contextPromise = null;
      state.contextData = data;
      return data;
    }, function (error) {
      state.contextPromise = null;
      warn('Sayfa bağlamı alınamadı:', error);
      return null;
    });

    return state.contextPromise;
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

  function evaluateCampaign() {
    if (state.hasEvaluated) {
      return Promise.resolve(state.evaluationResult);
    }

    if (state.evaluationPromise) {
      return state.evaluationPromise;
    }

    state.evaluationPromise = requestPageContext().then(function (contextData) {
      if (!contextData) {
        state.evaluationPromise = null;
        return null;
      }

      if (!contextData.context || contextData.eligible === false) {
        state.evaluationPromise = null;
        state.hasEvaluated = true;
        state.evaluationResult = null;
        debug('Bu kullanıcı veya sayfa için Pollido değerlendirmesi yapılmadı.');
        return null;
      }

      return requestEvaluation(contextData.context, 2).then(function (data) {
        state.evaluationPromise = null;
        state.hasEvaluated = true;
        var campaigns = Array.isArray(data.campaigns) ? data.campaigns : [];
        var campaign = null;

        for (var index = 0; index < campaigns.length; index += 1) {
          if (
            campaigns[index] &&
            campaigns[index].html &&
            campaigns[index].trackingToken
          ) {
            campaign = campaigns[index];
            break;
          }
        }

        state.evaluationResult = campaign;
        if (!campaign) {
          debug('Bu ziyaretçi için uygun kampanya bulunamadı.');
        }

        return campaign;
      });
    }).catch(function (error) {
      state.evaluationPromise = null;
      warn('Kampanya değerlendirmesi başarısız:', error);
      return null;
    });

    return state.evaluationPromise;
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
      debug('Snooze bilgisi kaydedilemedi:', error);
    }
  }

  function scheduleCampaign(campaign, force) {
    if (!campaign || !campaign.html || !campaign.trackingToken) {
      return;
    }

    if (!force && isSnoozed(campaign.id)) {
      debug('Kampanya snooze süresi nedeniyle gösterilmedi:', campaign.id);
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
      "style-src 'unsafe-inline'",
      'img-src https: http: data:',
      'font-src https: data:',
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
      warn('Impression kaydedilemedi:', error);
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
      warn('Etkileşim kaydedilemedi:', error);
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
      warn('Kampanya HTML\'i hazırlanamadı:', error);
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
    host.setAttribute('aria-label', campaign.name || 'Pollido kampanyası');
    host.style.position = 'fixed';
    host.style.inset = '0';
    host.style.zIndex = '2147483647';
    host.style.width = '100%';
    host.style.height = '100%';
    host.style.pointerEvents = 'auto';

    var iframe = document.createElement('iframe');
    iframe.title = campaign.name || 'Pollido kampanyası';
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
        debug('Kampanya iframe\'i odaklanamadı:', error);
      }
    });

    state.host = host;
    state.iframe = iframe;
    host.appendChild(iframe);
    document.body.appendChild(host);
    debug('Kampanya gösteriliyor:', campaign.id);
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

  function init() {
    window.addEventListener('message', handleFrameMessage);
    document.addEventListener('click', handleTriggerClick, true);
    window.addEventListener('pollido:open', function () {
      evaluateCampaign().then(function (campaign) {
        scheduleCampaign(campaign, true);
      });
    });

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
