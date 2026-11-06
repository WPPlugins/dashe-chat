/* Dashe Chat WordPress loader. GPL-2.0-or-later. */
(function () {
  'use strict';
  var config = document.currentScript;
  if (!config || window.__dasheWordPressLoader) return;
  var key = config.getAttribute('data-dashe-wp-key') || '';
  if (!/^pk_live_[A-Za-z0-9]{16,64}$/.test(key)) return;
  window.__dasheWordPressLoader = true;
  var loaded = false;
  function load() {
    if (loaded || window.__dasheLoaded || document.querySelector('script[data-dashe-key]')) return;
    if (config.getAttribute('data-dashe-wp-consent') === 'true' && window.dasheChatConsent !== true) return;
    loaded = true;
    var widget = document.createElement('script');
    widget.src = 'https://www.getdashe.com/widget.js';
    widget.async = true;
    widget.setAttribute('data-dashe-key', key);
    widget.setAttribute('data-dashe-remember-visitors', config.getAttribute('data-dashe-wp-remember') === 'true' ? 'true' : 'false');
    widget.setAttribute('data-dashe-wordpress', '1.1.1');
    widget.addEventListener('error', function () {
      widget.remove();
      loaded = false;
      // A later consent event may retry. Never retry in a loop on a customer's site.
    });
    document.head.appendChild(widget);
  }
  document.addEventListener('dashe:consent', load);
  load();
}());
