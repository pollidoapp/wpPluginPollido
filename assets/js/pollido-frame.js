/*!
 * Pollido WordPress campaign frame runtime.
 * Runs inside a sandboxed iframe and communicates with the parent via postMessage.
 */
(function () {
  'use strict';

  var body = document.body;
  var campaignId = body ? body.getAttribute('data-pollido-campaign-id') || '' : '';
  var openInNewTab = body ? body.getAttribute('data-pollido-open-new-tab') === '1' : true;
  var baseUrl = body ? body.getAttribute('data-pollido-base-url') || window.location.href : window.location.href;

  function closestByAttribute(element, attribute) {
    while (element && element.nodeType === 1) {
      if (element.hasAttribute(attribute)) {
        return element;
      }
      element = element.parentElement;
    }
    return null;
  }

  function isSafeUrl(value) {
    if (!value || typeof value !== 'string') {
      return false;
    }

    try {
      var parsed = new URL(value, baseUrl);
      return parsed.protocol === 'http:' ||
        parsed.protocol === 'https:' ||
        parsed.protocol === 'mailto:' ||
        parsed.protocol === 'tel:';
    } catch (error) {
      return false;
    }
  }

  function postToParent(type, details) {
    var payload = {
      type: type,
      campaignId: campaignId
    };

    if (details) {
      Object.keys(details).forEach(function (key) {
        payload[key] = details[key];
      });
    }

    window.parent.postMessage(payload, '*');
  }

  function openLink(href) {
    if (!openInNewTab || !isSafeUrl(href)) {
      return false;
    }

    var opened = window.open(new URL(href, baseUrl).href, '_blank');
    if (opened) {
      try {
        opened.opener = null;
      } catch (error) {}
    }
    return !!opened;
  }

  function handleClick(event) {
    var target = event.target || event.srcElement;

    var mhActionElement = closestByAttribute(target, 'data-mh-action');
    if (mhActionElement) {
      var mhAction = mhActionElement.getAttribute('data-mh-action');
      var mhUrl = mhActionElement.getAttribute('data-mh-url') || '';

      if (mhAction === 'close') {
        event.preventDefault();
        event.stopPropagation();
        postToParent('pollido:close', { href: mhUrl });
        return;
      }

      if (mhAction === 'click') {
        event.preventDefault();
        event.stopPropagation();
        var mhOpened = openLink(mhUrl);
        postToParent('pollido:click', { href: mhUrl, opened: mhOpened });
        return;
      }
    }

    var closeElement = closestByAttribute(target, 'data-pollido-close');
    if (closeElement) {
      event.preventDefault();
      event.stopPropagation();
      var closeHref = closeElement.getAttribute('data-href') || closeElement.getAttribute('href') || '';
      postToParent('pollido:close', { href: closeHref });
      return;
    }

    var clickElement = closestByAttribute(target, 'data-pollido-click');
    if (clickElement) {
      event.preventDefault();
      event.stopPropagation();
      var clickHref = clickElement.getAttribute('href') || clickElement.getAttribute('data-href') || '';
      var opened = openLink(clickHref);
      postToParent('pollido:click', { href: clickHref, opened: opened });
      return;
    }

    var isOverlay = false;
    if (target && target.classList) {
      isOverlay = target.classList.contains('mh-overlay');
    }
    if (!isOverlay && target && target.hasAttribute) {
      isOverlay = target.hasAttribute('data-pollido-overlay');
    }

    if (isOverlay) {
      event.preventDefault();
      postToParent('pollido:close', { href: '' });
    }
  }

  function handleKeydown(event) {
    if (event.key === 'Escape' || event.keyCode === 27) {
      event.preventDefault();
      postToParent('pollido:close', { href: '' });
      return;
    }

    if (event.key !== 'Tab' && event.keyCode !== 9) {
      return;
    }

    var focusable = document.querySelectorAll(
      'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
    );
    if (!focusable.length) {
      event.preventDefault();
      return;
    }

    var first = focusable[0];
    var last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  }

  function pad(value) {
    return value < 10 ? '0' + value : String(value);
  }

  function updateCountdown(element) {
    var endValue = element.getAttribute('data-mh-end') || element.getAttribute('data-end') || '';
    var end = new Date(endValue).getTime();

    if (isNaN(end)) {
      element.textContent = '';
      return;
    }

    var difference = end - Date.now();
    if (difference <= 0) {
      element.textContent = '00:00:00';
      return;
    }

    var seconds = Math.floor(difference / 1000);
    var days = Math.floor(seconds / 86400);
    seconds -= days * 86400;
    var hours = Math.floor(seconds / 3600);
    seconds -= hours * 3600;
    var minutes = Math.floor(seconds / 60);
    seconds -= minutes * 60;
    var text = (days > 0 ? days + 'g ' : '') + pad(hours) + ':' + pad(minutes) + ':' + pad(seconds);
    element.textContent = text;
  }

  function startCountdowns() {
    var countdowns = document.querySelectorAll('[data-mh-end], [data-pollido-countdown]');
    for (var index = 0; index < countdowns.length; index += 1) {
      updateCountdown(countdowns[index]);
      window.setInterval(function (element) {
        return function () {
          updateCountdown(element);
        };
      }(countdowns[index]), 1000);
    }
  }

  document.addEventListener('click', handleClick, true);
  document.addEventListener('keydown', handleKeydown, true);
  startCountdowns();

  var dialog = document.querySelector('[role="dialog"]');
  if (dialog && typeof dialog.focus === 'function') {
    dialog.focus();
  }
})();
