/*!
 * YukiCat Slider 1.0.15 lazy gate (plain ES2017, no dependencies).
 *
 * Supported route/content events on document:
 * - pjax:complete
 * - pjax:end
 * - post-load
 *
 * Intentionally avoids a blanket MutationObserver.
 * Loads frontend.js (31,401 B) then init.js (6,049 B) in order exactly once
 * when live DOM matches 'yukicat-slider,.yukicat-bas-container'.
 */
(function (window, document) {
  'use strict';

  var config = window.yukicatSliderGateConfig;
  var nonce = document.currentScript && document.currentScript.nonce;
  if (
    !config ||
    !config.selector ||
    !config.frontend ||
    !config.frontend.id ||
    !config.frontend.src ||
    !config.init ||
    !config.init.id ||
    !config.init.src
  ) {
    return;
  }

  if (window.__yukicatSliderGateBound) {
    return;
  }
  window.__yukicatSliderGateBound = true;

  var SUPPORTED_EVENTS = Array.isArray(config.events) && config.events.length
    ? config.events
    : ['pjax:complete', 'pjax:end', 'post-load'];

  var frontendLoaded = false;
  var initLoaded = false;
  var inFlight = null;

  function hasSliderMarkup() {
    return Boolean(document.querySelector(config.selector));
  }

  function removeOwnElement(script) {
    if (script && script.parentNode) {
      script.parentNode.removeChild(script);
    }
  }

  function loadScriptOnce(entry) {
    return new Promise(function (resolve, reject) {
      var existing = document.getElementById(entry.id);
      if (existing) {
        // A late original WP enqueue owns its existing tag. Do not run the
        // initializer ahead of its frontend script being evaluated.
        if (entry === config.frontend && typeof window.YukiCatSlider !== 'function') {
          reject(new Error('Existing slider frontend still pending'));
          return;
        }
        resolve();
        return;
      }

      var script = document.createElement('script');
      script.id = entry.id;
      script.src = entry.src;
      script.async = false;
      if (nonce) {
        script.nonce = nonce;
      }

      var settled = false;

      function cleanup() {
        script.removeEventListener('load', onLoad);
        script.removeEventListener('error', onError);
      }

      function onLoad() {
        if (settled) {
          return;
        }
        settled = true;
        cleanup();
        resolve();
      }

      function onError() {
        if (settled) {
          return;
        }
        settled = true;
        cleanup();
        removeOwnElement(script);
        reject(new Error('Failed to load script: ' + entry.src));
      }

      script.addEventListener('load', onLoad);
      script.addEventListener('error', onError);

      var target = document.head || document.body || document.documentElement;
      if (!target) {
        cleanup();
        reject(new Error('No DOM container available for script: ' + entry.src));
        return;
      }
      target.appendChild(script);
    });
  }

  function ensureLoaded() {
    if (!hasSliderMarkup()) {
      return Promise.resolve();
    }
    if (frontendLoaded && initLoaded) {
      return Promise.resolve();
    }
    if (inFlight) {
      return inFlight;
    }

    var chain = frontendLoaded
      ? Promise.resolve()
      : loadScriptOnce(config.frontend).then(function () {
          frontendLoaded = true;
        });

    inFlight = chain
      .then(function () {
        if (initLoaded) {
          return undefined;
        }
        return loadScriptOnce(config.init).then(function () {
          initLoaded = true;
        });
      })
      .then(
        function () {
          inFlight = null;
        },
        function (err) {
          inFlight = null;
          throw err;
        }
      );

    return inFlight;
  }

  function triggerCheck() {
    if (inFlight) {
      return;
    }
    ensureLoaded().catch(function (err) {
      if (window.console && typeof window.console.error === 'function') {
        window.console.error('[yukicat-slider-gate]', err);
      }
    });
  }

  for (var i = 0; i < SUPPORTED_EVENTS.length; i++) {
    document.addEventListener(SUPPORTED_EVENTS[i], triggerCheck);
  }

  if (document.readyState === 'interactive' || document.readyState === 'complete') {
    triggerCheck();
  } else {
    document.addEventListener('DOMContentLoaded', triggerCheck);
  }
})(window, document);
