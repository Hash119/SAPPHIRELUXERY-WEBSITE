/**
 * Sapphire Luxury Aesthetics - Meta Pixel & Conversion Attribution Tracker
 * Dataset / Pixel ID: 605421619245953
 * Tracks PageView, ViewContent (treatment pages), and Contact (WhatsApp / Phone Call clicks)
 */
(function () {
  var PIXEL_ID = '605421619245953';

  if (!window.fbq) {
    !(function (f, b, e, v, n, t, s) {
      if (f.fbq) return;
      n = f.fbq = function () {
        n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments);
      };
      if (!f._fbq) f._fbq = n;
      n.push = n;
      n.loaded = !0;
      n.version = '2.0';
      n.queue = [];
      t = b.createElement(e);
      t.async = !0;
      t.src = v;
      s = b.getElementsByTagName(e)[0];
      s.parentNode.insertBefore(t, s);
    })(window, document, 'script', 'https://connect.facebook.net/en_US/fbevents.js');
  }

  window.fbq('init', PIXEL_ID);
  window.fbq('track', 'PageView');

  // Fire ViewContent on dedicated treatment & blog pages
  var path = (window.location.pathname || '/').toLowerCase();
  if (path !== '/' && path !== '/index.html') {
    window.fbq('track', 'ViewContent', {
      content_name: document.title || path,
      content_category: path.indexOf('/blog/') !== -1 ? 'Clinical Blog' : 'Medical Aesthetics Treatment'
    });
  }

  // Persist utm_campaign & fbclid in sessionStorage for booking/inquiry attribution
  try {
    var params = new URLSearchParams(window.location.search);
    ['utm_source', 'utm_medium', 'utm_campaign', 'fbclid'].forEach(function (k) {
      var v = params.get(k);
      if (v) sessionStorage.setItem('sapphire_' + k, v);
    });
  } catch (e) {}

  // Track WhatsApp & Phone Call clicks as Meta Contact events
  document.addEventListener('click', function (evt) {
    var link = evt.target && evt.target.closest ? evt.target.closest('a[href]') : null;
    if (!link) return;
    var href = (link.getAttribute('href') || '').toLowerCase();
    if (href.indexOf('wa.me') !== -1 || href.indexOf('api.whatsapp.com') !== -1) {
      window.fbq('track', 'Contact', {
        content_name: document.title || 'Sapphire Skin Clinic',
        content_category: 'WhatsApp Inquiry'
      });
    } else if (href.indexOf('tel:') === 0) {
      window.fbq('track', 'Contact', {
        content_name: document.title || 'Sapphire Skin Clinic',
        content_category: 'Phone Call'
      });
    }
  });
})();
